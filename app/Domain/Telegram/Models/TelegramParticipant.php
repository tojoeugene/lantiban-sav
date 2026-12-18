<?php

namespace App\Domain\Telegram\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Personne vue par Telegram, retrouvée par son identifiant numérique, jamais
 * par son `username` (docs/04 §4, R08).
 *
 * @property int $id
 * @property int $telegram_user_id
 * @property string|null $username
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $language_code
 * @property bool $is_bot
 * @property CarbonImmutable|null $updated_from_telegram_at
 */
#[Fillable(['telegram_user_id', 'username', 'first_name', 'last_name', 'language_code', 'is_bot', 'updated_from_telegram_at'])]
class TelegramParticipant extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'integer',
            'is_bot' => 'boolean',
            'updated_from_telegram_at' => 'immutable_datetime',
        ];
    }
}
