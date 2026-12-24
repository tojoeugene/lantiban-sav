<?php

namespace App\Domain\Notifications\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Notification enregistrée (AD-4). Identifiants seulement, publiés après
 * validation ; le temps réel la signale sur `user.{id}` (AD-5).
 */
class NotificationCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $notificationId,
        public readonly int $userId,
    ) {}
}
