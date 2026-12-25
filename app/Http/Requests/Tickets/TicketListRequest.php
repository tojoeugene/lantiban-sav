<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Queries\TicketListFilters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paramètres d'URL de la liste des tickets. Aucune erreur de validation : une
 * valeur invalide compte comme absente (Q59), jamais une page d'erreur. La
 * route est protégée par `can:tickets.view`.
 */
class TicketListRequest extends FormRequest
{
    private const ID_PATTERN = '/^[1-9]\d{0,17}$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @param  bool  $global  l'utilisateur a l'accès global : « Tous » ; sinon « Tout mon périmètre »
     */
    public function filters(bool $global): TicketListFilters
    {
        $view = TicketListView::tryFrom($this->queryString(TicketListFilters::KEY_VIEW) ?? '') ?? TicketListView::Mine;

        // « Tous » sans accès global : la vue par défaut (Q59). « Tout mon
        // périmètre » avec l'accès global : « Tous », les mêmes tickets (Q78).
        $view = match (true) {
            $view === TicketListView::All && ! $global => TicketListView::Mine,
            $view === TicketListView::Perimeter && $global => TicketListView::All,
            default => $view,
        };

        $statuses = [];
        foreach (explode(',', $this->queryString(TicketListFilters::KEY_STATUS) ?? '') as $value) {
            $status = TicketStatus::tryFrom($value);

            if ($status !== null) {
                $statuses[] = $status;
            }
        }

        $priorities = [];
        foreach (explode(',', $this->queryString(TicketListFilters::KEY_PRIORITY) ?? '') as $value) {
            $priority = TicketPriority::tryFrom($value);

            if ($priority !== null) {
                $priorities[] = $priority;
            }
        }

        return new TicketListFilters(
            view: $view,
            statuses: $statuses,
            priorities: $priorities,
            teamId: $this->queryId(TicketListFilters::KEY_TEAM),
            agentId: $this->queryId(TicketListFilters::KEY_AGENT),
            overdue: $this->queryString(TicketListFilters::KEY_OVERDUE) === '1',
        );
    }

    private function queryString(string $key): ?string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : null;
    }

    private function queryId(string $key): ?int
    {
        $value = $this->queryString($key);

        return $value !== null && preg_match(self::ID_PATTERN, $value) === 1 ? (int) $value : null;
    }
}
