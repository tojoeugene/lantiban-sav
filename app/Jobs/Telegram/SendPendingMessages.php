<?php

namespace App\Jobs\Telegram;

use App\Domain\Messages\Actions\SendNextReply;
use App\Domain\Messages\Exceptions\SendFailed;
use App\Domain\Messages\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoi des réponses d'un chat, dans l'ordre (R10, E03-REQ-26). Seul point qui
 * nomme la file `telegram-outbound` ; seuls `ReplyToConversation`, `RetryReply`
 * et la reprise `sav:requeue-lost-work` (Q82) le lancent (INV-2).
 *
 * Sous le verrou du chat, il envoie la plus ancienne réponse en attente puis se
 * relâche : tout de suite s'il en reste, après le délai voulu en cas de
 * limitation ou d'erreur temporaire. Attendre est un `release`, pas un échec :
 * `$tries = 0`. Un `release` ne fait rien sur la file `sync` des tests, alors
 * qu'un nouvel envoi différé s'y exécuterait sans fin.
 *
 * Le verrou (90 s) et le délai du job (80 s) couvrent l'envoi d'un fichier, pour lequel
 * Telegram dispose de 60 s : le verrou ne doit pas expirer avant la fin du job.
 *
 * Un worker tué en plein envoi laisse la réponse `pending` avec sa date de
 * tentative : le job qui revient la passe en échec « incertain » au lieu de la
 * renvoyer (R10, Q27).
 */
class SendPendingMessages implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Illimité : les attentes sont des `release`, pas des échecs. */
    public int $tries = 0;

    /** Seules les exceptions comptent : 3 au plus. */
    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    /** Inférieur au `retry_after` de Redis (90 s) ; supérieur aux 60 s d'attente de Telegram pour un fichier (Q48 §5). */
    public int $timeout = 80;

    /** Durée du verrou d'unicité, en secondes. */
    public int $uniqueFor = 600;

    public function __construct(public readonly int $chatId)
    {
        $this->onQueue('telegram-outbound');
    }

    public function uniqueId(): string
    {
        return (string) $this->chatId;
    }

    /**
     * Met le job du chat en file pour une réponse enregistrée. Si la file est
     * indisponible, la réponse passe en échec (« Réessayer » apparaît) au lieu
     * de rester `pending` sans job, et la requête n'échoue pas : le texte
     * enregistré n'est pas perdu.
     */
    public static function dispatchFor(Message $message): void
    {
        try {
            static::dispatch($message->telegram_chat_id);
        } catch (Throwable) {
            app(SendNextReply::class)->abandonMessage($message);
        }
    }

    public static function lockKey(int $chatId): string
    {
        return "telegram:outbound:chat:{$chatId}";
    }

    public function handle(SendNextReply $send): void
    {
        $lock = Cache::lock(self::lockKey($this->chatId), 90);

        if (! $lock->get()) {
            // Un autre job du même chat envoie : on repasse juste après.
            $this->release(2);

            return;
        }

        try {
            $next = $send->handle($this->chatId);
        } catch (Throwable $e) {
            // Ni texte, ni liaisons SQL, ni token dans le journal du worker ni
            // dans `failed_jobs` (INV-4).
            throw SendFailed::from($e);
        } finally {
            $lock->release();
        }

        if ($next !== null) {
            $this->release($next);
        }
    }

    public function failed(Throwable $e): void
    {
        // `telegram_chats.id` interne : jamais l'identifiant du chat chez Telegram.
        Log::warning('Telegram reply job failed', ['telegram_chat_id' => $this->chatId]);

        // Aucun job ne reviendra : les réponses du chat ne restent pas `pending`.
        // Après un dépassement du délai, Laravel appelle `failed()` depuis le
        // processus qui tient encore le verrou du chat : on abandonne sans
        // l'exiger. Pour toute autre erreur, un verrou tenu veut dire qu'un autre
        // processus envoie peut-être l'une d'elles : sans attendre, on les lui
        // laisse ; à défaut, la reprise des 10 minutes les remet en file (Q82).
        try {
            $lock = Cache::lock(self::lockKey($this->chatId), 90);
            $owned = (bool) $lock->get();

            if (! $owned && ! $e instanceof TimeoutExceededException) {
                return;
            }

            try {
                app(SendNextReply::class)->abandon($this->chatId);
            } finally {
                if ($owned) {
                    $lock->release();
                }
            }
        } catch (Throwable) {
            Log::warning('Telegram reply abandon failed', ['telegram_chat_id' => $this->chatId]);
        }
    }
}
