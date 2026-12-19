<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Liste des tickets du périmètre (F10, Q55 §7) : du plus récent au plus
 * ancien (date de création, puis identifiant), 50 par page. Les vues et les
 * filtres viennent avec la story 4.6.
 */
class ListTickets
{
    public const PER_PAGE = 50;

    /**
     * @return LengthAwarePaginator<int, Ticket>
     */
    public function handle(User $user, Perimeter $perimeter): LengthAwarePaginator
    {
        return Ticket::query()
            ->visibleTo($user, $perimeter)
            ->with(['team:id,name', 'assignee:id,name'])
            ->orderByDesc('tickets.created_at')
            ->orderByDesc('tickets.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
