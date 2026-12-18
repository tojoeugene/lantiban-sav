<?php

namespace App\Domain\Telegram\Models;

use App\Domain\Telegram\Enums\ChatType;
use Carbon\CarbonImmutable;
use Database\Factories\TelegramChatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Discussion Telegram d'un bot ; l'identifiant Telegram n'est jamais la clé
 * primaire (AD-10).
 *
 * @property int $id
 * @property int $telegram_bot_id
 * @property int $telegram_chat_id
 * @property ChatType $type
 * @property string|null $title
 * @property string|null $username
 * @property bool $is_forum
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read TelegramBot $bot
 * @property-read TelegramParticipant|null $participant
 */
#[Fillable(['telegram_bot_id', 'telegram_chat_id', 'type', 'title', 'username', 'is_forum'])]
#[UseFactory(TelegramChatFactory::class)]
class TelegramChat extends Model
{
    /** @use HasFactory<TelegramChatFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_chat_id' => 'integer',
            'type' => ChatType::class,
            'is_forum' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TelegramBot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(TelegramBot::class, 'telegram_bot_id');
    }

    /**
     * Interlocuteur d'une discussion privée : Telegram donne à ce chat
     * l'identifiant de la personne. Pour un groupe, rien ne correspond.
     *
     * @return BelongsTo<TelegramParticipant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(TelegramParticipant::class, 'telegram_chat_id', 'telegram_user_id');
    }

    /**
     * @return HasMany<TelegramChatMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(TelegramChatMember::class, 'telegram_chat_id');
    }
}
