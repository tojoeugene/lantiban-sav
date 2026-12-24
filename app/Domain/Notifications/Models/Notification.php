<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\NotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Notification d'un utilisateur (F15, Q62). `type` reste une chaîne : une ligne
 * écrite par une version plus récente s'affiche avec le texte générique au lieu
 * de faire échouer la page (Q72). Seule `CreateNotification` insère.
 *
 * @property int $id
 * @property int $user_id
 * @property string $event_id
 * @property string $type
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'event_id', 'type', 'data', 'read_at'])]
#[UseFactory(NotificationFactory::class)]
class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Notifications du seul destinataire : chacun ne lit, n'ouvre et ne marque
     * que les siennes (R17, Q72).
     *
     * @param  Builder<Notification>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('notifications.user_id', $user->id);
    }
}
