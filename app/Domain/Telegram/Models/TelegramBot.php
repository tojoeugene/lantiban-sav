<?php

namespace App\Domain\Telegram\Models;

use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Enums\BotStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TelegramBotFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bot Telegram. Le token et le secret webhook sont chiffrés en base, cachés à
 * la sérialisation et ne quittent jamais le serveur (INV-4).
 *
 * @property int $id
 * @property string $name
 * @property int $telegram_bot_id
 * @property string|null $username
 * @property string $token_encrypted
 * @property string|null $webhook_secret
 * @property int $default_team_id
 * @property BotStatus $status
 * @property CarbonImmutable|null $token_registered_at
 * @property CarbonImmutable|null $status_checked_at
 * @property CarbonImmutable|null $webhook_last_error_at
 * @property-read Team $defaultTeam
 */
#[UseFactory(TelegramBotFactory::class)]
class TelegramBot extends Model
{
    /** @use HasFactory<TelegramBotFactory> */
    use HasFactory;

    /** Chemin public du webhook (la route arrive avec la story 2.2). */
    public const WEBHOOK_PATH = 'webhooks/telegram';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'telegram_bot_id',
        'username',
        'default_team_id',
        'status',
        'token_registered_at',
        'status_checked_at',
        'webhook_last_error_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['token_encrypted', 'webhook_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'status' => BotStatus::class,
            'token_registered_at' => 'immutable_datetime',
            'status_checked_at' => 'immutable_datetime',
            'webhook_last_error_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function defaultTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'default_team_id');
    }

    /**
     * Token en clair, pour les seuls appels à la Bot API (INV-4).
     */
    public function token(): string
    {
        return $this->token_encrypted;
    }

    /**
     * Remplace le token ; le cast `encrypted` le chiffre à l'écriture.
     */
    public function setToken(#[\SensitiveParameter] string $token): static
    {
        $this->token_encrypted = $token;

        return $this;
    }

    /**
     * Adresse webhook propre à ce bot (Q37).
     */
    public function webhookUrl(): string
    {
        $base = (string) config('sav.telegram.webhook_base_url');

        return rtrim($base, '/').'/'.self::WEBHOOK_PATH.'/'.$this->id;
    }
}
