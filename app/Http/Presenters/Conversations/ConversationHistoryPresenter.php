<?php

namespace App\Http\Presenters\Conversations;

use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Http\Presenters\Concerns\NamesAssignments;
use App\Http\Presenters\Concerns\NamesTags;
use Illuminate\Support\Collection;

/**
 * Lignes de l'historique d'une conversation telles que le frontend les reçoit
 * (F18, Q70 §7) : la phrase française est construite ici, jamais en
 * TypeScript. Une action que la section ne sait pas dire est ignorée.
 */
class ConversationHistoryPresenter
{
    use NamesAssignments;
    use NamesTags;

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array{id: int, author: string|null, sentence: string, at: string}>
     */
    public function present(Collection $logs): array
    {
        $teams = $this->assignmentNames(Team::class, $logs, ActivityAction::ConversationAssigned, 'team_id');
        $users = $this->assignmentNames(User::class, $logs, ActivityAction::ConversationAssigned, 'user_id');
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
            ActivityAction::ConversationAssigned => $this->assigned($details, $teams, $users),
            ActivityAction::ConversationClosed => 'a fermé la conversation',
            ActivityAction::ConversationReopened => 'a rouvert la conversation',
            ActivityAction::ConversationPriorityChanged => $this->priorityChanged($details),
            default => $this->tagSentence($log),
        };
    }

    /**
     * « Réaffecté » seulement quand la conversation avait un responsable.
     *
     * @param  array<string, mixed>  $details
     * @param  array<int, string>  $teams
     * @param  array<int, string>  $users
     */
    private function assigned(array $details, array $teams, array $users): string
    {
        $target = $this->assignmentTarget($details, $teams, $users);
        $from = (array) ($details['from'] ?? []);

        if ($target === '') {
            return 'a affecté la conversation';
        }

        if (($from['user_id'] ?? null) !== null) {
            $previous = $this->assignmentTarget($from, $teams, $users);

            if ($previous !== '') {
                return "a réaffecté la conversation de {$previous} à {$target}";
            }
        }

        return "a affecté la conversation à {$target}";
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function priorityChanged(array $details): string
    {
        $from = ConversationPriority::tryFrom((string) ($details['from'] ?? ''));
        $to = ConversationPriority::tryFrom((string) ($details['to'] ?? ''));

        return $from !== null && $to !== null
            ? "a changé la priorité de {$from->label()} à {$to->label()}"
            : 'a changé la priorité';
    }
}
