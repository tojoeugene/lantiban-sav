<?php

namespace App\Domain\Notifications\Actions;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Events\NotificationCreated;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Tickets\Models\Ticket;

/**
 * Seule écriture d'une notification (F15). Le compte doit être actif et voir
 * l'élément au moment de la création (INV-1, Q72 §3). Relancée pour le même
 * événement, elle ne crée ni ne signale rien de plus.
 */
class CreateNotification
{
    /**
     * @param  array<string, int|string>  $data
     */
    public function handle(string $eventId, int $userId, NotificationType $type, array $data): void
    {
        $user = User::query()->find($userId);

        if ($user === null || ! $user->is_active || ! $this->sees($user, $type, $data)) {
            return;
        }

        $notification = Notification::query()->createOrFirst(
            ['user_id' => $userId, 'event_id' => $eventId],
            ['type' => $type->value, 'data' => $data],
        );

        if ($notification->wasRecentlyCreated) {
            NotificationCreated::dispatch($notification->id, $userId);
        }
    }

    /**
     * @param  array<string, int|string>  $data
     */
    private function sees(User $user, NotificationType $type, array $data): bool
    {
        $id = $data[$type->elementKey()] ?? null;

        return $type->concernsConversation()
            ? Conversation::query()->visibleTo($user)->whereKey($id)->exists()
            : Ticket::query()->visibleTo($user)->whereKey($id)->exists();
    }
}
