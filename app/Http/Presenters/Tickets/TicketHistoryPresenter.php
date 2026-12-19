<?php

namespace App\Http\Presenters\Tickets;

use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use Illuminate\Support\Collection;

/**
 * Lignes de l'historique d'un ticket telles que le frontend les reçoit
 * (F18, Q57 §6) : la phrase française est construite ici, jamais en
 * TypeScript. Une action que la section ne sait pas dire est ignorée.
 */
class TicketHistoryPresenter
{
    private const FIELD_LABELS = [
        'title' => 'le titre',
        'description' => 'la description',
        'priority' => 'la priorité',
        'due_at' => "l'échéance",
        'customer_id' => 'le client',
    ];

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array{id: int, author: string|null, sentence: string, at: string}>
     */
    public function present(Collection $logs): array
    {
        $teams = $this->names(Team::class, $logs, 'team_id');
        $users = $this->names(User::class, $logs, 'user_id');
        $entries = [];

        foreach ($logs as $log) {
            $sentence = $this->sentence($log, $teams, $users);

            if ($sentence === null) {
                continue;
            }

            $entries[] = [
                'id' => $log->id,
                'author' => $log->user?->name,
                'sentence' => $sentence,
                'at' => $log->created_at->toIso8601ZuluString(),
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, string>  $teams
     * @param  array<int, string>  $users
     */
    private function sentence(ActivityLog $log, array $teams, array $users): ?string
    {
        $details = $log->details ?? [];

        return match (ActivityAction::tryFrom($log->action)) {
            ActivityAction::TicketCreated => 'a créé le ticket',
            ActivityAction::TicketAssigned => $this->assigned($details, $teams, $users),
            ActivityAction::TicketMessagesAdded => $this->messagesAdded($details),
            ActivityAction::TicketStatusChanged => $this->statusChanged($details),
            ActivityAction::TicketUpdated => $this->updated($details),
            ActivityAction::TicketCommentAdded => 'a ajouté un commentaire',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<int, string>  $teams
     * @param  array<int, string>  $users
     */
    private function assigned(array $details, array $teams, array $users): string
    {
        $team = $teams[(int) ($details['team_id'] ?? 0)] ?? null;
        $agent = $users[(int) ($details['user_id'] ?? 0)] ?? null;
        $target = implode(' · ', array_filter([$team, $agent], fn (?string $name): bool => $name !== null));

        return $target === '' ? 'a affecté le ticket' : "a affecté le ticket à {$target}";
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function messagesAdded(array $details): string
    {
        $ids = $details['message_ids'] ?? [];
        $count = is_array($ids) ? count($ids) : 0;

        return $count === 1 ? 'a ajouté 1 message' : "a ajouté {$count} messages";
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function statusChanged(array $details): string
    {
        $from = TicketStatus::tryFrom((string) ($details['from'] ?? ''));
        $to = TicketStatus::tryFrom((string) ($details['to'] ?? ''));

        return $from !== null && $to !== null
            ? "a changé le statut de {$from->label()} à {$to->label()}"
            : 'a changé le statut';
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function updated(array $details): string
    {
        $fields = array_values(array_filter((array) ($details['fields'] ?? []), 'is_string'));

        if ($fields === ['priority']) {
            $priority = (array) ($details['priority'] ?? []);
            $from = TicketPriority::tryFrom((string) ($priority['from'] ?? ''));
            $to = TicketPriority::tryFrom((string) ($priority['to'] ?? ''));

            if ($from !== null && $to !== null) {
                return "a changé la priorité de {$from->label()} à {$to->label()}";
            }
        }

        if ($fields === ['due_at']) {
            return "a changé l'échéance";
        }

        $labels = array_values(array_filter(array_map(fn (string $field): ?string => self::FIELD_LABELS[$field] ?? null, $fields)));

        if ($labels === []) {
            return 'a modifié le ticket';
        }

        $last = array_pop($labels);

        return 'a modifié '.($labels === [] ? $last : implode(', ', $labels).' et '.$last);
    }

    /**
     * Noms actuels des équipes ou des agents cités par `ticket.assigned`.
     *
     * @param  class-string<Team|User>  $model
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, string>
     */
    private function names(string $model, Collection $logs, string $key): array
    {
        $ids = $logs
            ->filter(fn (ActivityLog $log): bool => $log->action === ActivityAction::TicketAssigned->value)
            ->map(fn (ActivityLog $log): mixed => ($log->details ?? [])[$key] ?? null)
            ->filter(fn (mixed $id): bool => is_int($id))
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> */
        return $model::query()->whereKey($ids)->pluck('name', 'id')->all();
    }
}
