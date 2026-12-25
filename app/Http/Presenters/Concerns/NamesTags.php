<?php

namespace App\Http\Presenters\Concerns;

use App\Domain\Activity\Models\ActivityLog;

/**
 * Phrases des lignes de tag de l'historique (F18, Q76), partagées par les
 * conversations, les tickets et les fiches. Le nom est celui inscrit au moment
 * de l'action : il reste lisible après un renommage ou une suppression.
 */
trait NamesTags
{
    private function tagSentence(ActivityLog $log): ?string
    {
        $name = (string) data_get($log->details, 'name', '');

        return match (true) {
            str_ends_with($log->action, '.tag_added') => "a ajouté le tag « {$name} »",
            str_ends_with($log->action, '.tag_removed') => "a retiré le tag « {$name} »",
            default => null,
        };
    }
}
