<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;

/**
 * Vue et filtres de la liste des tickets, déjà validés (Q59) : une valeur
 * invalide est devenue absente avant d'arriver ici. Les clés d'URL sont
 * définies ici une seule fois.
 */
final readonly class TicketListFilters
{
    public const KEY_VIEW = 'vue';

    public const KEY_STATUS = 'statut';

    public const KEY_PRIORITY = 'priorite';

    public const KEY_TEAM = 'equipe';

    public const KEY_AGENT = 'agent_id';

    public const KEY_OVERDUE = 'en_retard';

    /** @var list<TicketStatus> */
    public array $statuses;

    /** @var list<TicketPriority> */
    public array $priorities;

    /**
     * @param  list<TicketStatus>  $statuses  dédoublonnés, dans l'ordre de l'énumération
     * @param  list<TicketPriority>  $priorities  dédoublonnées, dans l'ordre de l'énumération
     */
    public function __construct(
        public TicketListView $view = TicketListView::Mine,
        array $statuses = [],
        array $priorities = [],
        public ?int $teamId = null,
        public ?int $agentId = null,
        public bool $overdue = false,
    ) {
        $this->statuses = array_values(array_filter(
            TicketStatus::cases(),
            fn (TicketStatus $status): bool => in_array($status, $statuses, true),
        ));
        $this->priorities = array_values(array_filter(
            TicketPriority::cases(),
            fn (TicketPriority $priority): bool => in_array($priority, $priorities, true),
        ));
    }

    /**
     * Copie avec d'autres valeurs (normalisation des menus).
     */
    public function with(?int $teamId, ?int $agentId): self
    {
        return new self($this->view, $this->statuses, $this->priorities, $teamId, $agentId, $this->overdue);
    }

    /**
     * Paramètres d'URL de la seule vue (hors défaut) et des filtres actifs.
     *
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        return array_filter([
            self::KEY_VIEW => $this->view === TicketListView::Mine ? null : $this->view->value,
            self::KEY_STATUS => $this->statuses === []
                ? null
                : implode(',', array_map(fn (TicketStatus $status): string => $status->value, $this->statuses)),
            self::KEY_PRIORITY => $this->priorities === []
                ? null
                : implode(',', array_map(fn (TicketPriority $priority): string => $priority->value, $this->priorities)),
            self::KEY_TEAM => $this->teamId,
            self::KEY_AGENT => $this->agentId,
            self::KEY_OVERDUE => $this->overdue ? '1' : null,
        ], fn (string|int|null $value): bool => $value !== null);
    }
}
