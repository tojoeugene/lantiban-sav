<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Messages\Models\Message;
use App\Domain\Messages\TelegramContent;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;

/**
 * Applique un message modifié sur Telegram (R13, Q35, Q40 §4). À appeler dans
 * la transaction du traitement de l'update, sous le verrou du chat.
 *
 * Un message enregistré ne change que par son contenu et sa date de
 * modification : ni type, ni pièces jointes, ni date d'origine, ni contenu
 * brut, ni conversation, ni événement. Un message inconnu est enregistré
 * comme un message entrant avec ses deux dates.
 */
class RecordEditedMessage
{
    public function __construct(private readonly RecordIncomingMessage $incoming) {}

    /**
     * @param  array<string, mixed>  $message  objet `edited_message` de Telegram, déjà validé (`edit_date` entier)
     * @param  string|null  $rawJson  le même objet en JSON, tel que reçu
     * @param  int|null  $threadId  sujet du message dans un groupe à sujets (Q39 §1)
     */
    public function handle(TelegramBot $bot, TelegramChat $chat, TelegramParticipant $sender, array $message, ?string $rawJson = null, ?int $threadId = null): void
    {
        $editedAt = CarbonImmutable::createFromTimestampUTC((int) $message['edit_date']);

        $stored = $this->find($chat, $message);

        if ($stored === null) {
            if ($this->incoming->handle($bot, $chat, $sender, $message, $rawJson, $threadId, $editedAt) !== null) {
                return;
            }

            // L'insertion a perdu une course : le message existe maintenant.
            // Il est relu sous verrou et traité comme un message connu, pour
            // qu'une modification plus récente s'applique.
            $stored = $this->find($chat, $message);

            if ($stored === null) {
                return;
            }
        }

        // Update rejoué ou arrivé dans le désordre : la modification la plus
        // récente l'emporte.
        if ($stored->edited_at !== null && $editedAt->lessThan($stored->edited_at)) {
            return;
        }

        $stored->forceFill([
            'content' => TelegramContent::content($message),
            'edited_at' => $editedAt,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function find(TelegramChat $chat, array $message): ?Message
    {
        return Message::query()
            ->where('telegram_chat_id', $chat->id)
            ->where('telegram_message_id', (int) $message['message_id'])
            ->lockForUpdate()
            ->first();
    }
}
