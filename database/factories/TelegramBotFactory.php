<?php

namespace Database\Factories;

use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Models\TelegramBot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bot de test : token manifestement faux, aucun appel à Telegram.
 *
 * @extends Factory<TelegramBot>
 */
class TelegramBotFactory extends Factory
{
    protected $model = TelegramBot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $botId = fake()->unique()->numberBetween(7_100_000_000, 7_199_999_999);

        return [
            'name' => 'Lantiban SAV',
            'telegram_bot_id' => $botId,
            'username' => 'LantibanSAV_bot',
            'token_encrypted' => $botId.':TEST-'.fake()->regexify('[A-Za-z0-9_-]{20}'),
            'webhook_secret' => null,
            'default_team_id' => fn (): int => Team::query()->create(['name' => 'Support '.fake()->unique()->numerify('####')])->id,
            'status' => BotStatus::WebhookNotConfigured,
            'token_registered_at' => now(),
        ];
    }

    public function withStatus(BotStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
