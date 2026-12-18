<?php

namespace Database\Factories;

use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Membre présent d'un chat de test ; `left()` pour un membre parti (Q39 §3).
 *
 * @extends Factory<TelegramChatMember>
 */
class TelegramChatMemberFactory extends Factory
{
    protected $model = TelegramChatMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_chat_id' => TelegramChat::factory()->group(),
            'telegram_participant_id' => TelegramParticipant::factory(),
            'status' => ChatMemberStatus::Member,
            'joined_at' => now()->subDays(10),
            'left_at' => null,
        ];
    }

    public function left(): static
    {
        return $this->state(fn (): array => [
            'status' => ChatMemberStatus::Left,
            'left_at' => now()->subDay(),
        ]);
    }
}
