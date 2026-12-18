<?php

namespace App\Domain\Telegram\Models;

use App\Domain\Telegram\Enums\UpdateStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Update brut reçu de Telegram, conservé une seule fois par bot (AD-9). Le
 * contenu brut ne sort jamais des journaux ni des réponses HTTP (INV-4).
 *
 * @property int $id
 * @property int $telegram_bot_id
 * @property int $update_id
 * @property string $update_type
 * @property array<string, mixed> $payload
 * @property UpdateStatus $status
 * @property int $attempts
 * @property string|null $error_message
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property-read TelegramBot $bot
 */
#[Fillable(['status', 'attempts', 'error_message', 'processed_at'])]
class TelegramUpdate extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $hidden = ['payload'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => UpdateStatus::class,
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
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
