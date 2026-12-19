<?php

namespace App\Domain\Conversations\Models;

use App\Domain\Conversations\Enums\ConversationKind;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Models\TelegramChat;
use App\Policies\ConversationPolicy;
use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Conversation d'une discussion Telegram (une par discussion privée, une par
 * sujet dans un groupe à sujets). L'affectation passe par le service de
 * `app/Domain/Assignments` (INV-7), jamais par ce modèle.
 *
 * @property int $id
 * @property int $telegram_chat_id
 * @property int|null $telegram_message_thread_id
 * @property string|null $topic_name
 * @property int|null $team_id
 * @property int|null $assigned_user_id
 * @property ConversationStatus $status
 * @property ConversationPriority $priority
 * @property int $unread_count
 * @property CarbonImmutable|null $last_message_at
 * @property-read TelegramChat $chat
 * @property-read Team|null $team
 * @property-read User|null $assignedUser
 * @property-read Message|null $lastMessage  Chargé par `ListConversations` seulement.
 */
#[Fillable(['telegram_chat_id', 'telegram_message_thread_id', 'team_id', 'status', 'priority', 'unread_count'])]
#[UseFactory(ConversationFactory::class)]
#[UsePolicy(ConversationPolicy::class)]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'priority' => ConversationPriority::class,
            'unread_count' => 'integer',
            'last_message_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TelegramChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegramChat::class, 'telegram_chat_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Conversations que l'utilisateur peut lire (AD-2, R17) : toutes avec
     * `conversations.view_all`, aucune sans `conversations.view`, sinon celles
     * de ses équipes et celles qui lui sont affectées. Seule source de
     * visibilité : liste, compteur, détail, fil et policy la réutilisent.
     * `$perimeter` : un périmètre déjà construit pour la requête, pour ne pas
     * relire les équipes à chaque appel.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, ?Perimeter $perimeter = null): void
    {
        $perimeter ??= Perimeter::for($user);

        if ($perimeter->globalFor(Permission::ConversationsViewAll)) {
            return;
        }

        if (! $user->hasPermission(Permission::ConversationsView)) {
            $query->whereRaw('false');

            return;
        }

        $query->where(fn (Builder $q) => $q
            ->whereIn('conversations.team_id', $perimeter->teamIds())
            ->orWhere('conversations.assigned_user_id', $user->id));
    }

    /**
     * Conversations où l'une de ces identités a écrit un message entrant
     * (Q50 §5, Q54 §4). Ne dit rien de la visibilité : à chaîner avec `visibleTo`.
     *
     * @param  Builder<Conversation>  $query
     * @param  list<int>  $participantIds
     */
    #[Scope]
    protected function writtenBy(Builder $query, array $participantIds): void
    {
        $query->whereExists(fn ($messages) => $messages
            ->select(DB::raw(1))
            ->from('messages')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->where('messages.direction', MessageDirection::Incoming->value)
            ->whereIn('messages.sender_participant_id', $participantIds));
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('conversations.status', ConversationStatus::Open->value);
    }

    /**
     * Nom affiché (Q43 §4) : l'interlocuteur d'une discussion privée, le titre
     * d'un groupe. À défaut, « Participant » ou « Groupe » et l'identifiant
     * Telegram du chat.
     */
    public function displayName(): string
    {
        $chat = $this->chat;

        if ($chat->type === ChatType::Private) {
            return $chat->participant?->displayName() ?? 'Participant '.$chat->telegram_chat_id;
        }

        $title = trim((string) $chat->title);

        return $title !== '' ? $title : 'Groupe '.$chat->telegram_chat_id;
    }

    public function kind(): ConversationKind
    {
        return ConversationKind::fromChatType($this->chat->type);
    }

    /**
     * Sujet d'un groupe à sujets (Q36, Q44) : « # Livraisons », sinon
     * « Sujet n° 12 » tant que son nom est inconnu ; nul hors sujet.
     */
    public function topicLabel(): ?string
    {
        if ($this->telegram_message_thread_id === null) {
            return null;
        }

        $name = trim((string) $this->topic_name);

        return $name !== '' ? '# '.$name : 'Sujet n° '.$this->telegram_message_thread_id;
    }
}
