<?php

namespace App\Jobs\Telegram;

use App\Domain\Messages\Actions\RecordIncomingMessage;
use App\Domain\Telegram\Actions\UpsertChat;
use App\Domain\Telegram\Actions\UpsertParticipant;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Exceptions\UpdateFailed;
use App\Domain\Telegram\Models\TelegramUpdate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Point d'entrée de la réception, comme les contrôleurs : il appelle les
 * actions de Telegram et de Messages. Traite un update enregistré (AD-9) : un message privé crée ou met à jour
 * participant, chat, conversation et message dans une seule transaction, sous
 * un verrou par chat ; tout autre type est marqué `ignored`. Après 3 échecs
 * l'update reste en base, `failed`, avec une erreur sans contenu (INV-4).
 */
class ProcessUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public int $timeout = 60;

    public function __construct(public readonly int $updateId)
    {
        $this->onQueue('telegram-inbound');
    }

    public function handle(
        UpsertParticipant $participants,
        UpsertChat $chats,
        RecordIncomingMessage $messages,
    ): void {
        try {
            // Hors transaction : le compteur de tentatives survit aux annulations.
            TelegramUpdate::query()
                ->whereKey($this->updateId)
                ->where('status', UpdateStatus::Received)
                ->increment('attempts');

            $update = TelegramUpdate::query()->findOrFail($this->updateId);

            if ($update->status !== UpdateStatus::Received) {
                return;
            }

            $message = $update->payload['message'] ?? null;

            if ($update->update_type === 'message' && is_array($message) && ! is_array($message['chat'] ?? null)) {
                throw new MalformedUpdate('message.chat missing');
            }

            if ($update->update_type !== 'message'
                || ! is_array($message)
                || ($message['chat']['type'] ?? null) !== ChatType::Private->value) {
                // Canaux (Q11), groupes (story suivante), messages modifiés,
                // callbacks et types inconnus.
                $update->forceFill([
                    'status' => UpdateStatus::Ignored,
                    'processed_at' => now(),
                ])->save();

                return;
            }

            foreach (['message_id', 'date'] as $field) {
                if (! is_int($message[$field] ?? null)) {
                    throw new MalformedUpdate("message.{$field} missing");
                }
            }
            if (! is_int($message['chat']['id'] ?? null)) {
                throw new MalformedUpdate('message.chat missing');
            }
            if (! is_array($message['from'] ?? null) || ! is_int($message['from']['id'] ?? null)) {
                throw new MalformedUpdate('message.from missing');
            }

            $bot = $update->bot;
            $lockKey = "telegram:chat:{$bot->id}:{$message['chat']['id']}";

            // `block()` attend le verrou au lieu de relâcher le job, ce qui
            // consommerait une des 3 tentatives (AD-9).
            Cache::lock($lockKey, 60)->block(10, function () use ($update, $bot, $message, $participants, $chats, $messages): void {
                DB::transaction(function () use ($update, $bot, $message, $participants, $chats, $messages): void {
                    $current = TelegramUpdate::query()->lockForUpdate()->findOrFail($update->id);

                    if ($current->status !== UpdateStatus::Received) {
                        return;
                    }

                    $sender = $participants->handle($message['from']);
                    $chat = $chats->handle($bot, $message['chat']);
                    $messages->handle($bot, $chat, $sender, $message, $this->rawMessage($current));

                    $current->forceFill([
                        'status' => UpdateStatus::Processed,
                        'processed_at' => now(),
                        'error_message' => null,
                    ])->save();
                });
            });
        } catch (Throwable $e) {
            // Ni charge utile ni liaisons SQL dans le journal du worker ni dans
            // `failed_jobs` (INV-4).
            throw UpdateFailed::from($e);
        }
    }

    /**
     * Objet `message` en JSON tel que stocké : relu en objets (pas en tableaux)
     * pour que `{}` ne devienne pas `[]`.
     */
    private function rawMessage(TelegramUpdate $update): ?string
    {
        $payload = json_decode((string) $update->getRawOriginal('payload'));

        return is_object($payload) && isset($payload->message)
            ? json_encode($payload->message, JSON_THROW_ON_ERROR)
            : null;
    }

    public function failed(Throwable $e): void
    {
        TelegramUpdate::query()->whereKey($this->updateId)->where('status', UpdateStatus::Received)->update([
            'status' => UpdateStatus::Failed,
            'error_message' => $e->getMessage(),
        ]);

        Log::warning('Telegram update failed', [
            'telegram_update_id' => $this->updateId,
            'telegram_bot_id' => TelegramUpdate::query()->whereKey($this->updateId)->value('telegram_bot_id'),
        ]);
    }
}
