<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Conversations\Actions\FindOrCreateConversation;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Messages\TelegramContent;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un message entrant dans la conversation de sa discussion
 * (R11, R14, R25, R26, R27, Q40). À appeler dans la transaction du traitement de
 * l'update, sous le verrou du chat.
 */
class RecordIncomingMessage
{
    public function __construct(private readonly FindOrCreateConversation $conversations) {}

    /**
     * @param  array<string, mixed>  $message  objet `message` de Telegram, déjà validé
     * @param  string|null  $rawJson  le même objet en JSON, tel que reçu (objets vides `{}` conservés)
     * @param  int|null  $threadId  sujet du message dans un groupe à sujets (Q39 §1) ; nul pour une
     *                              discussion privée (une seule conversation, E02-REQ-20) ou hors sujet
     * @param  CarbonImmutable|null  $editedAt  date de modification d'un message modifié dont l'original est
     *                                          inconnu (Q35) ; nul pour un message jamais modifié
     * @return Message|null null si le message était déjà enregistré (aucun effet)
     */
    public function handle(TelegramBot $bot, TelegramChat $chat, TelegramParticipant $sender, array $message, ?string $rawJson = null, ?int $threadId = null, ?CarbonImmutable $editedAt = null): ?Message
    {
        $conversation = $this->conversations->handle($bot, $chat, $threadId);

        $telegramMessageId = (int) $message['message_id'];
        $date = CarbonImmutable::createFromTimestampUTC((int) $message['date']);

        $replyTo = $message['reply_to_message']['message_id'] ?? null;
        $replyToId = is_int($replyTo)
            ? Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('telegram_message_id', $replyTo)
                ->value('id')
            : null;

        $type = TelegramContent::type($message);

        $inserted = Message::query()->insertOrIgnore([
            'conversation_id' => $conversation->id,
            'telegram_chat_id' => $chat->id,
            'telegram_message_id' => $telegramMessageId,
            'sender_participant_id' => $sender->id,
            'direction' => MessageDirection::Incoming->value,
            'message_type' => $type->value,
            'content' => TelegramContent::content($message),
            'reply_to_message_id' => $replyToId,
            'telegram_date' => $date,
            'edited_at' => $editedAt,
            'raw_payload' => $rawJson ?? json_encode($message, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 0) {
            return null;
        }

        $stored = Message::query()
            ->where('telegram_chat_id', $chat->id)
            ->where('telegram_message_id', $telegramMessageId)
            ->firstOrFail();

        // Référence du fichier seulement : la récupération est un job lancé après la
        // validation de la transaction, la réception n'appelle jamais Telegram (AD-9, Q47 §1).
        $file = TelegramContent::file($message, $type);
        $fetchId = null;

        if ($file !== null) {
            $attachment = Attachment::query()->forceCreate($file + [
                'message_id' => $stored->id,
                'status' => AttachmentStatus::Pending,
            ]);

            $fetchId = $attachment->id;
        }

        // Une seule instruction SQL : compteur, réouverture (R25) et date du
        // dernier message, qui garde la plus récente si les updates arrivent
        // dans le désordre.
        $latest = $conversation->last_message_at !== null && $conversation->last_message_at->greaterThan($date)
            ? $conversation->last_message_at
            : $date;

        $conversation->increment('unread_count', 1, [
            'status' => ConversationStatus::Open,
            'last_message_at' => $latest,
        ]);

        MessageReceived::dispatch($stored->id, $conversation->id);

        if ($fetchId !== null) {
            // Après la validation et après `MessageReceived` : une file indisponible ne
            // doit ni faire échouer la réception ni l'empêcher. La pièce jointe reste
            // `pending` ; `sav:fetch-pending-attachments` la remet en file (Q47 §1).
            // Bloc, pas flèche : le job est mis en file à la destruction du `PendingDispatch`,
            // qui doit se produire dans le `rescue`.
            DB::afterCommit(static fn () => rescue(static function () use ($fetchId): void {
                FetchTelegramAttachment::dispatch($fetchId);
            }, report: true));
        }

        return $stored;
    }
}
