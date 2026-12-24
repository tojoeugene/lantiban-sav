<?php

namespace App\Http\Presenters\Concerns;

use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use Illuminate\Support\Collection;

/**
 * Noms des équipes et des agents cités par les lignes d'affectation de
 * l'historique (F18), partagés par les tickets et les conversations.
 */
trait NamesAssignments
{
    /**
     * Noms actuels des équipes ou des agents cités par les lignes `$action`,
     * nouvelles valeurs comme anciennes (`from`).
     *
     * @param  class-string<Team|User>  $model
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, string>
     */
    private function assignmentNames(string $model, Collection $logs, ActivityAction $action, string $key): array
    {
        $ids = $logs
            ->filter(fn (ActivityLog $log): bool => $log->action === $action->value)
            ->flatMap(fn (ActivityLog $log): array => [
                data_get($log->details, $key),
                data_get($log->details, "from.{$key}"),
            ])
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

    /**
     * « équipe · agent », ou ce qui est connu ; chaîne vide sinon.
     *
     * @param  array<array-key, mixed>  $details
     * @param  array<int, string>  $teams
     * @param  array<int, string>  $users
     */
    private function assignmentTarget(array $details, array $teams, array $users): string
    {
        $team = $teams[(int) ($details['team_id'] ?? 0)] ?? null;
        $agent = $users[(int) ($details['user_id'] ?? 0)] ?? null;

        return implode(' · ', array_filter([$team, $agent], fn (?string $name): bool => $name !== null));
    }
}
