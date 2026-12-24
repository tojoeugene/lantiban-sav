<?php

namespace App\Domain\Assignments\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'historique des affectations d'une conversation (R11, Q09). Écrite
 * par `AssignmentService` seulement (INV-7).
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $team_id
 * @property int|null $user_id
 * @property int $assigned_by
 * @property CarbonImmutable $assigned_at
 * @property CarbonImmutable|null $unassigned_at
 */
class ConversationAssignment extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assigned_at' => 'immutable_datetime',
            'unassigned_at' => 'immutable_datetime',
        ];
    }
}
