<?php

namespace Database\Factories;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Message de test, entrant par défaut. Le chat est celui de la conversation.
 * Une note interne n'a ni identifiant ni date Telegram.
 *
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'telegram_chat_id' => fn (array $attributes): int => (int) Conversation::query()->whereKey($attributes['conversation_id'])->value('telegram_chat_id'),
            'telegram_message_id' => fake()->unique()->numberBetween(1, 2_000_000_000),
            'sender_participant_id' => TelegramParticipant::factory(),
            'sender_user_id' => null,
            'direction' => MessageDirection::Incoming,
            'message_type' => MessageType::Text,
            'content' => fake()->sentence(),
            'reply_to_message_id' => null,
            'telegram_date' => now(),
            'send_status' => null,
        ];
    }

    public function incoming(): static
    {
        return $this->state(fn (): array => [
            'direction' => MessageDirection::Incoming,
            'sender_user_id' => null,
            'send_status' => null,
        ]);
    }

    public function outgoing(User $user): static
    {
        return $this->state(fn (): array => [
            'direction' => MessageDirection::Outgoing,
            'sender_participant_id' => null,
            'sender_user_id' => $user->id,
            'send_status' => 'sent',
        ]);
    }

    public function internal(User $user): static
    {
        return $this->state(fn (): array => [
            'direction' => MessageDirection::Internal,
            'telegram_message_id' => null,
            'sender_participant_id' => null,
            'sender_user_id' => $user->id,
            'telegram_date' => null,
            'send_status' => null,
        ]);
    }

    public function ofType(MessageType $type, ?string $content = null): static
    {
        return $this->state(fn (): array => [
            'message_type' => $type,
            'content' => $content,
        ]);
    }
}
