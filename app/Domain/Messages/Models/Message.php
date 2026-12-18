<?php

namespace App\Domain\Messages\Models;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Message d'une conversation. `telegram_chat_id` est le chat de la
 * conversation : l'unicité de l'identifiant Telegram se vérifie dans ce chat.
 * Une note interne (`direction = internal`) n'atteint jamais Telegram (INV-2).
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $telegram_chat_id
 * @property int|null $telegram_message_id
 * @property int|null $sender_participant_id
 * @property int|null $sender_user_id
 * @property MessageDirection $direction
 * @property MessageType $message_type
 * @property string|null $content
 * @property int|null $reply_to_message_id
 * @property CarbonImmutable|null $telegram_date
 * @property CarbonImmutable|null $edited_at
 * @property string|null $send_status
 * @property CarbonImmutable|null $send_attempted_at
 * @property string|null $error_message
 * @property array<string, mixed>|null $raw_payload
 * @property-read Conversation $conversation
 * @property-read TelegramParticipant|null $sender
 * @property-read Message|null $replyTo
 * @property-read Collection<int, Attachment> $attachments
 */
class Message extends Model
{
    /**
     * @var list<string>
     */
    protected $hidden = ['raw_payload'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'message_type' => MessageType::class,
            'raw_payload' => 'array',
            'telegram_date' => 'immutable_datetime',
            'edited_at' => 'immutable_datetime',
            'send_attempted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<TelegramChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegramChat::class, 'telegram_chat_id');
    }

    /**
     * @return BelongsTo<TelegramParticipant, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(TelegramParticipant::class, 'sender_participant_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }
}
