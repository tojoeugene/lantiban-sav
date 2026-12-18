<?php

namespace Database\Factories;

use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Participant Telegram de test ; noms et `username` se remplacent par test.
 *
 * @extends Factory<TelegramParticipant>
 */
class TelegramParticipantFactory extends Factory
{
    protected $model = TelegramParticipant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_user_id' => fake()->unique()->numberBetween(100_000, 2_000_000_000),
            'username' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'language_code' => 'fr',
            'is_bot' => false,
        ];
    }
}
