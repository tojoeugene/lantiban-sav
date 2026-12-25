<?php

namespace App\Domain\Messages\Models;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Messages\Contracts\LinkedMessageAccess;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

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
 * @property SendStatus|null $send_status
 * @property CarbonImmutable|null $send_attempted_at
 * @property string|null $error_message
 * @property SendFailure|null $send_failure
 * @property array<string, mixed>|null $raw_payload
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Conversation $conversation
 * @property-read TelegramParticipant|null $sender
 * @property-read User|null $senderUser
 * @property-read Message|null $replyTo
 * @property-read Collection<int, Attachment> $attachments
 * @property-read Collection<int, Mention> $mentions
 */
#[UseFactory(MessageFactory::class)]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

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
            'send_status' => SendStatus::class,
            'send_failure' => SendFailure::class,
            'raw_payload' => 'array',
            'telegram_date' => 'immutable_datetime',
            'edited_at' => 'immutable_datetime',
            'send_attempted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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

    /**
     * Mentions enregistrées, par position dans le texte (R18).
     *
     * @return HasMany<Mention, $this>
     */
    public function mentions(): HasMany
    {
        return $this->hasMany(Mention::class)->orderBy('offset');
    }

    /**
     * Auteur d'une réponse ou d'une note : utilisateur de l'application.
     *
     * @return BelongsTo<User, $this>
     */
    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * Messages des conversations que l'utilisateur peut lire (AD-2) : une seule
     * source, celle de `Conversation::visibleTo`. C'est la portée du fil et de
     * la sélection de messages.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function inVisibleConversations(Builder $query, User $user, ?Perimeter $perimeter = null): void
    {
        $query->whereIn('messages.conversation_id', Conversation::query()->visibleTo($user, $perimeter)->select('conversations.id'));
    }

    /**
     * Portée élargie (R17, Q60) : les messages des conversations lisibles, ou,
     * sans les notes internes, ceux liés à un ticket visible. Réservée au
     * détail du ticket et aux pièces jointes. Les deux branches restent
     * groupées : un « ou » nu échapperait aux filtres chaînés.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, ?Perimeter $perimeter = null): void
    {
        $perimeter ??= Perimeter::for($user);
        $linked = app(LinkedMessageAccess::class)->messageIds($user, $perimeter);

        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $c) => $c->inVisibleConversations($user, $perimeter))
            ->orWhere(fn (Builder $l) => $l->withoutNotes()->whereIn('messages.id', $linked)));
    }

    /**
     * Messages vus du client : entrants et réponses, jamais une note (R27).
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function withoutNotes(Builder $query): void
    {
        $query->whereIn('messages.direction', [MessageDirection::Incoming->value, MessageDirection::Outgoing->value]);
    }

    /**
     * Du plus récent au plus ancien : date Telegram, sinon date
     * d'enregistrement, puis identifiant (Q44 §1). Même expression que l'index
     * `messages_conversation_timeline_index`.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function timeline(Builder $query): void
    {
        $query->orderByRaw('COALESCE(messages.telegram_date, messages.created_at) DESC, messages.id DESC');
    }

    /**
     * Date d'affichage et de tri du message (Q44 §1).
     */
    public function sentAt(): CarbonImmutable
    {
        return $this->telegram_date ?? $this->created_at;
    }

    /**
     * Début du texte, sinon le type en toutes lettres (Q44 §3).
     */
    public function preview(): string
    {
        $content = trim((string) $this->content);

        return $content !== '' ? Str::limit($content, 100) : $this->message_type->label();
    }
}
