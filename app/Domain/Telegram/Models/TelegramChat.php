<?php

namespace App\Domain\Telegram\Models;

use App\Domain\Telegram\Enums\ChatType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 */
#[Fillable(['telegram_bot_id', 'telegram_chat_id', 'type', 'title', 'username', 'is_forum'])]
class TelegramChat extends Model
{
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
}
