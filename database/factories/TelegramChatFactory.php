<?php

namespace Database\Factories;

use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Chat Telegram de test : privé par défaut (l'identifiant du chat est celui de
 * la personne), `group()` et `forum()` pour les groupes (identifiants négatifs).
 *
 * @extends Factory<TelegramChat>
 */
class TelegramChatFactory extends Factory
{
    protected $model = TelegramChat::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_bot_id' => TelegramBot::factory(),
            'telegram_chat_id' => fake()->unique()->numberBetween(100_000, 2_000_000_000),
            'type' => ChatType::Private,
            'title' => null,
            'username' => null,
            'is_forum' => false,
        ];
    }

    public function private(): static
    {
        return $this->state(fn (): array => [
            'telegram_chat_id' => fake()->unique()->numberBetween(100_000, 2_000_000_000),
            'type' => ChatType::Private,
            'title' => null,
            'is_forum' => false,
        ]);
    }

    public function group(?string $title = 'Groupe de test'): static
    {
        return $this->state(fn (): array => [
            'telegram_chat_id' => -1_000_000_000_000 - fake()->unique()->numberBetween(1, 999_999_999),
            'type' => ChatType::Supergroup,
            'title' => $title,
            'is_forum' => false,
        ]);
    }

    public function forum(?string $title = 'Groupe à sujets'): static
    {
        return $this->group($title)->state(fn (): array => ['is_forum' => true]);
    }
}
