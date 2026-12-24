<?php

namespace App\Domain\Conversations\Queries;

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Models\Conversation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Historique d'une conversation (F18, Q61 §8) : les 50 dernières lignes dont
 * elle est le sujet, de la plus récente à la plus ancienne (ordre
 * d'enregistrement). L'appelant a déjà résolu une conversation visible (INV-1).
 */
class ConversationHistory
{
    public const LIMIT = 50;

    /**
     * @return Collection<int, ActivityLog>
     */
    public function handle(Conversation $conversation): Collection
    {
        return ActivityLog::query()
            ->where('subject_type', $conversation->getMorphClass())
            ->where('subject_id', $conversation->id)
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
