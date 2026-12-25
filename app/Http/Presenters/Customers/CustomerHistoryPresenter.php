<?php

namespace App\Http\Presenters\Customers;

use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Http\Presenters\Concerns\NamesTags;
use Illuminate\Support\Collection;

/**
 * Lignes de l'historique d'une fiche client ou participant telles que le
 * frontend les reçoit (F18, Q66, Q76) : la phrase française est construite ici.
 * Une modification nomme les champs, jamais leurs valeurs (Q54). Une action que
 * la section ne sait pas dire est ignorée.
 */
class CustomerHistoryPresenter
{
    use NamesTags;

    private const FIELD_LABELS = [
        'name' => 'le nom',
        'email' => "l'e-mail",
        'phone' => 'le téléphone',
        'notes' => 'les notes',
    ];

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array{id: int, author: string|null, sentence: string, at: string}>
     */
    public function present(Collection $logs): array
    {
        $identities = $this->identityNames($logs);
        $entries = [];

        foreach ($logs as $log) {
            $sentence = $this->sentence($log, $identities);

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
     * @param  array<int, string>  $identities
     */
    private function sentence(ActivityLog $log, array $identities): ?string
    {
        $details = $log->details ?? [];
        $identity = $identities[(int) ($details['participant_id'] ?? 0)] ?? null;

        return match (ActivityAction::tryFrom($log->action)) {
            ActivityAction::CustomerCreated => 'a créé la fiche',
            ActivityAction::CustomerUpdated => $this->updated($details),
            ActivityAction::CustomerIdentityLinked => $identity === null ? 'a lié une identité' : "a lié l'identité {$identity}",
            ActivityAction::CustomerIdentityUnlinked => $identity === null ? 'a délié une identité' : "a délié l'identité {$identity}",
            default => $this->tagSentence($log),
        };
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function updated(array $details): string
    {
        $labels = array_values(array_filter(array_map(
            fn (mixed $field): ?string => is_string($field) ? (self::FIELD_LABELS[$field] ?? null) : null,
            (array) ($details['fields'] ?? []),
        )));

        if ($labels === []) {
            return 'a modifié la fiche';
        }

        $last = array_pop($labels);

        return 'a modifié '.($labels === [] ? $last : implode(', ', $labels).' et '.$last);
    }

    /**
     * Noms actuels des identités citées, lus en une requête.
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, string>
     */
    private function identityNames(Collection $logs): array
    {
        $ids = $logs
            ->map(fn (ActivityLog $log): mixed => data_get($log->details, 'participant_id'))
            ->filter(fn (mixed $id): bool => is_int($id))
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (TelegramParticipant::query()->whereKey($ids)->get() as $participant) {
            $names[$participant->id] = $participant->displayName();
        }

        return $names;
    }
}
