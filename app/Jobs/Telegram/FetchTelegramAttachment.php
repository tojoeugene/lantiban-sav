<?php

namespace App\Jobs\Telegram;

use App\Domain\Messages\Actions\FetchAttachment;
use App\Domain\Messages\Exceptions\AttachmentFetchFailed;
use App\Domain\Telegram\TelegramApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Récupération d'un fichier reçu (F19, R19, R29, Q47). Seul point qui nomme la
 * file `default` pour les fichiers ; lancé après validation de la transaction
 * de réception (AD-9) par `RecordIncomingMessage` et par la commande
 * `sav:fetch-pending-attachments`.
 *
 * 3 tentatives au plus (Q42, Q47 §2). Une limitation de Telegram (429) est un
 * `release`, pas une tentative : `$tries = 0` et seules les exceptions comptent
 * (`$maxExceptions`). Un job qui revient sur une pièce jointe déjà traitée ne
 * fait rien.
 */
class FetchTelegramAttachment implements ShouldBeUnique, ShouldQueue, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Attente par défaut d'une limitation sans `retry_after`, en secondes. */
    private const DEFAULT_RETRY_AFTER = 5;

    /** Illimité : les attentes sont des `release`, pas des échecs. */
    public int $tries = 0;

    /** Seules les exceptions comptent : 3 au plus. */
    public int $maxExceptions = 3;

    /**
     * Attentes avant la 2e et la 3e tentative (Q47 §2).
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /** Inférieur au `retry_after` de Redis (90 s). */
    public int $timeout = 80;

    /** Un dépassement du délai compte comme une exception (filet de sécurité). */
    public bool $failOnTimeout = true;

    /** Durée du verrou d'unicité, en secondes. */
    public int $uniqueFor = 600;

    public function __construct(public readonly int $attachmentId)
    {
        $this->onQueue('default');
    }

    /**
     * Un seul job par pièce jointe : relancer `sav:fetch-pending-attachments`
     * ne multiplie pas les tentatives. Le verrou tient jusqu'à la fin du job,
     * attentes et nouvelles tentatives comprises ; relancer la commande après
     * `uniqueFor` secondes remet en file un job perdu.
     */
    public function uniqueId(): string
    {
        return (string) $this->attachmentId;
    }

    public function handle(FetchAttachment $fetch): void
    {
        try {
            $fetch->handle($this->attachmentId);
        } catch (TelegramApiException $e) {
            if ($e->isRateLimited()) {
                $this->release($e->retryAfter ?? self::DEFAULT_RETRY_AFTER);

                return;
            }

            // Le message d'une `TelegramApiException` est sûr, mais l'objet n'est pas gardé :
            // ni précédente, ni trace avec le token dans `failed_jobs` (INV-4).
            throw AttachmentFetchFailed::fromTelegram($e);
        } catch (AttachmentFetchFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            throw AttachmentFetchFailed::from($e);
        }
    }

    public function failed(Throwable $e): void
    {
        // `attachments.id` interne seulement (Q47 §8).
        Log::warning('Telegram attachment fetch failed', ['attachment_id' => $this->attachmentId]);

        try {
            app(FetchAttachment::class)->markFailed(
                $this->attachmentId,
                $e instanceof AttachmentFetchFailed ? $e->getMessage() : class_basename($e),
            );
        } catch (Throwable) {
            Log::warning('Telegram attachment fail marking failed', ['attachment_id' => $this->attachmentId]);
        }
    }
}
