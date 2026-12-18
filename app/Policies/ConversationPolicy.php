<?php

namespace App\Policies;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;

/**
 * Droits sur une conversation (R17) : une permission ET le périmètre de la
 * conversation (`Conversation::visibleTo`), jamais un nom de rôle (INV-1).
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::ConversationsView, $conversation);
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::MessagesReply, $conversation);
    }

    public function addNote(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::NotesCreate, $conversation);
    }

    public function update(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::ConversationsUpdate, $conversation);
    }

    private function allows(User $user, Permission $permission, Conversation $conversation): bool
    {
        return $user->hasPermission($permission)
            && Conversation::query()->visibleTo($user)->whereKey($conversation->getKey())->exists();
    }
}
