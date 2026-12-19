<?php

namespace Database\Factories;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Ticket de test sans équipe ni responsable ; les états le placent dans une
 * équipe, l'affectent ou le lient à un client. Le numéro ne touche jamais la
 * séquence réelle. Les tests posent `team_id` directement : ce code n'est pas
 * dans `app/`, hors de la règle INV-7.
 *
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_number' => fake()->unique()->numerify('FAC-######'),
            'customer_id' => null,
            'conversation_id' => null,
            'title' => fake()->sentence(4),
            'description' => null,
            'status' => TicketStatus::New,
            'priority' => TicketPriority::Normal,
            'team_id' => null,
            'assigned_user_id' => null,
            'created_by' => User::factory(),
            'due_at' => null,
            'resolved_at' => null,
            'closed_at' => null,
        ];
    }

    public function inTeam(Team $team): static
    {
        return $this->state(fn (): array => ['team_id' => $team->id]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (): array => ['assigned_user_id' => $user->id]);
    }

    public function createdBy(User $user): static
    {
        return $this->state(fn (): array => ['created_by' => $user->id]);
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->state(fn (): array => ['customer_id' => $customer->id]);
    }

    public function forConversation(Conversation $conversation): static
    {
        return $this->state(fn (): array => ['conversation_id' => $conversation->id]);
    }

    public function createdAt(CarbonInterface $date): static
    {
        return $this->state(fn (): array => ['created_at' => $date, 'updated_at' => $date]);
    }
}
