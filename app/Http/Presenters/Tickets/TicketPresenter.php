<?php

namespace App\Http\Presenters\Tickets;

use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\TicketListFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Tickets tels que le frontend les reçoit : tableaux explicites en camelCase,
 * jamais un modèle entier (INV-4). L'échéance est une date sans heure
 * (`AAAA-MM-JJ`), jamais décalée par le fuseau (INV-5).
 */
class TicketPresenter
{
    /**
     * @param  LengthAwarePaginator<int, Ticket>  $page
     * @return array<string, mixed>
     */
    public function page(LengthAwarePaginator $page): array
    {
        return [
            'data' => array_map(fn (Ticket $ticket): array => $this->row($ticket), array_values($page->items())),
            'pagination' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'prevUrl' => $page->previousPageUrl(),
                'nextUrl' => $page->nextPageUrl(),
            ],
        ];
    }

    /**
     * Page de la liste des tickets (F10, Q59) : les lignes détaillées, avec
     * « en retard » calculé par `Ticket::overdue()` seulement (AD-15).
     *
     * @param  LengthAwarePaginator<int, Ticket>  $page
     * @param  list<int>  $overdueIds
     * @return array<string, mixed>
     */
    public function listPage(LengthAwarePaginator $page, array $overdueIds): array
    {
        return [
            'data' => array_map(
                fn (Ticket $ticket): array => $this->listRow($ticket, in_array($ticket->id, $overdueIds, true)),
                array_values($page->items()),
            ),
            'pagination' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'prevUrl' => $page->previousPageUrl(),
                'nextUrl' => $page->nextPageUrl(),
            ],
        ];
    }

    /**
     * Ligne de la liste : celle de `row()` avec le client, le demandeur, la
     * date de création et « en retard ».
     *
     * @return array<string, mixed>
     */
    public function listRow(Ticket $ticket, bool $overdue): array
    {
        return [
            ...$this->row($ticket),
            'customer' => $ticket->customer === null ? null : ['id' => $ticket->customer->id, 'name' => $ticket->customer->name],
            'requester' => $this->user($ticket->requester),
            'createdAt' => $ticket->created_at->toIso8601ZuluString(),
            'overdue' => $overdue,
        ];
    }

    /**
     * Vue et filtres tels que le frontend les lit.
     *
     * @return array<string, mixed>
     */
    public function filters(TicketListFilters $filters): array
    {
        return [
            'view' => $filters->view->value,
            'statuses' => array_map(fn (TicketStatus $status): string => $status->value, $filters->statuses),
            'priorities' => array_map(fn (TicketPriority $priority): string => $priority->value, $filters->priorities),
            'teamId' => $filters->teamId,
            'agentId' => $filters->agentId,
            'overdue' => $filters->overdue,
        ];
    }

    /**
     * Lignes d'une liste restreinte (fiche client).
     *
     * @param  Collection<int, Ticket>  $tickets
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $tickets): array
    {
        return array_values($tickets->map(fn (Ticket $ticket): array => $this->row($ticket))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'dueAt' => $ticket->due_at?->format('Y-m-d'),
            'team' => $this->team($ticket->team),
            'assignee' => $this->user($ticket->assignee),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Ticket $ticket, ?int $conversationId = null, bool $overdue = false): array
    {
        return [
            ...$this->row($ticket),
            // Calculé par `Ticket::overdue()` seulement (AD-15), jamais ici.
            'overdue' => $overdue,
            'description' => $ticket->description,
            'customer' => $ticket->customer === null ? null : ['id' => $ticket->customer->id, 'name' => $ticket->customer->name],
            'requester' => $this->user($ticket->requester),
            'createdAt' => $ticket->created_at->toIso8601ZuluString(),
            'hasConversation' => $ticket->conversation_id !== null,
            // Conversation que l'utilisateur voit (permission et périmètre), sinon nul (Q56 §8).
            'conversationId' => $conversationId,
        ];
    }

    /**
     * Équipes proposées au dialogue « Nouveau ticket » : toutes, par nom, avec
     * leurs membres actifs par nom ; `mine` marque celles de l'utilisateur.
     *
     * @param  Collection<int, Team>  $teams
     * @param  list<int>  $mineIds
     * @return list<array{id: int, name: string, mine: bool, members: list<array{id: int, name: string}>}>
     */
    public function teamOptions(Collection $teams, array $mineIds): array
    {
        return array_values($teams->map(fn (Team $team): array => [
            'id' => $team->id,
            'name' => $team->name,
            'mine' => in_array($team->id, $mineIds, true),
            'members' => array_values($team->activeMembers->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
            ])->all()),
        ])->all());
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function team(?Team $team): ?array
    {
        return $team === null ? null : ['id' => $team->id, 'name' => $team->name];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function user(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }
}
