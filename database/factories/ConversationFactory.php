<?php

namespace Database\Factories;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramChat;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Conversation ouverte de test, sans équipe ni agent ; les états la placent
 * dans une équipe, l'affectent, la ferment ou fixent ses non-lus.
 *
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_chat_id' => TelegramChat::factory(),
            'telegram_message_thread_id' => null,
            'topic_name' => null,
            'team_id' => null,
            'assigned_user_id' => null,
            'status' => ConversationStatus::Open,
            'priority' => ConversationPriority::Normal,
            'unread_count' => 0,
            'last_message_at' => null,
        ];
    }

    public function forChat(TelegramChat $chat): static
    {
        return $this->state(fn (): array => ['telegram_chat_id' => $chat->id]);
    }

    public function inTeam(Team $team): static
    {
        return $this->state(fn (): array => ['team_id' => $team->id]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (): array => ['assigned_user_id' => $user->id]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => ConversationStatus::Closed]);
    }

    public function withPriority(ConversationPriority $priority): static
    {
        return $this->state(fn (): array => ['priority' => $priority]);
    }

    public function unread(int $count): static
    {
        return $this->state(fn (): array => ['unread_count' => $count]);
    }

    public function lastMessageAt(?CarbonInterface $date): static
    {
        return $this->state(fn (): array => ['last_message_at' => $date]);
    }

    public function topic(int $threadId, ?string $name): static
    {
        return $this->state(fn (): array => [
            'telegram_message_thread_id' => $threadId,
            'topic_name' => $name,
        ]);
    }
}
