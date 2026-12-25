<?php

namespace App\Domain\Activity\Queries;

use App\Domain\Activity\Models\ActivityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Historique d'une fiche (F18, Q66, Q76) : les 50 dernières lignes dont elle est
 * le sujet, de la plus récente à la plus ancienne (ordre d'enregistrement).
 * L'appelant a déjà résolu un élément visible (INV-1).
 */
class SubjectHistory
{
    public const LIMIT = 50;

    /**
     * @return Collection<int, ActivityLog>
     */
    public function handle(Model $subject): Collection
    {
        return ActivityLog::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
