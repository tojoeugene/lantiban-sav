<?php

namespace App\Domain\Conversations\Models;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramChat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 */
#[Fillable(['telegram_chat_id', 'telegram_message_thread_id', 'team_id', 'status', 'priority', 'unread_count'])]
class Conversation extends Model
{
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
}
