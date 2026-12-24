<?php

namespace App\Domain\Notifications\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lectures des notifications (E05-REQ-17), toujours limitées à leur
 * destinataire. Les plus récentes d'abord.
 */
class ListNotifications
{
    public const BELL_SIZE = 10;

    public const PAGE_SIZE = 50;

    /**
     * @return Collection<int, Notification>
     */
    public function bell(User $user): Collection
    {
        return Notification::query()->ownedBy($user)->orderByDesc('id')->limit(self::BELL_SIZE)->get();
    }

    /**
     * @return LengthAwarePaginator<int, Notification>
     */
    public function page(User $user): LengthAwarePaginator
    {
        return Notification::query()->ownedBy($user)->orderByDesc('id')->paginate(self::PAGE_SIZE);
    }

    public function hasUnread(User $user): bool
    {
        return Notification::query()->ownedBy($user)->whereNull('read_at')->exists();
    }

    /**
     * Une notification de l'utilisateur ; celle d'un autre est introuvable (404).
     */
    public function find(User $user, int $id): Notification
    {
        return Notification::query()->ownedBy($user)->findOrFail($id);
    }
}
