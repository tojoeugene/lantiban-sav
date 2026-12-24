<?php

namespace App\Domain\Notifications\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;

/**
 * « Tout marquer comme lu » (E05-REQ-18) : ses seules notifications, sans
 * toucher aux dates de lecture déjà posées.
 */
class MarkAllNotificationsRead
{
    public function handle(User $user): void
    {
        Notification::query()
            ->ownedBy($user)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
