<?php

namespace App\Domain\Notifications\Actions;

use App\Domain\Notifications\Models\Notification;

/**
 * Marque une notification lue (E05-REQ-18) ; la première date de lecture est
 * gardée. L'appelant a déjà vérifié qu'elle est la sienne.
 */
class MarkNotificationRead
{
    public function handle(Notification $notification): void
    {
        Notification::query()
            ->whereKey($notification->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
