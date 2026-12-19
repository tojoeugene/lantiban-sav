<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Collection;

/**
 * Tickets liés à une fiche client (Q55 §8) : ceux du périmètre de
 * l'utilisateur, les plus récents d'abord, 50 au plus.
 */
class CustomerTickets
{
    public const LIMIT = 50;

    /**
     * @return Collection<int, Ticket>
     */
    public function handle(User $user, Perimeter $perimeter, Customer $customer): Collection
    {
        return Ticket::query()
            ->visibleTo($user, $perimeter)
            ->where('tickets.customer_id', $customer->id)
            ->with(['team:id,name', 'assignee:id,name'])
            ->orderByDesc('tickets.created_at')
            ->orderByDesc('tickets.id')
            ->limit(self::LIMIT)
            ->get();
    }
}
