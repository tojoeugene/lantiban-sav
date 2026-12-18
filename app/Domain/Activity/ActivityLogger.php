<?php

namespace App\Domain\Activity;

use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Seul point d'écriture de l'historique. À appeler dans la transaction de
 * l'action qui change l'état (AD-12). `$details` ne porte jamais le contenu
 * d'un message.
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function record(?User $user, ActivityAction $action, Model $subject, array $details = []): ActivityLog
    {
        $log = new ActivityLog;
        $log->forceFill([
            'user_id' => $user?->getKey(),
            'action' => $action->value,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'details' => $details === [] ? null : $details,
        ]);
        $log->save();

        return $log;
    }
}
