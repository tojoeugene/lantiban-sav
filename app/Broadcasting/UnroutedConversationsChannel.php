<?php

namespace App\Broadcasting;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;

/**
 * Canal `conversations.unrouted` : les lignes des conversations sans équipe,
 * visibles seulement avec l'accès global `conversations.view_all` (R17, Q49 §13).
 */
class UnroutedConversationsChannel
{
    public function join(User $user): bool
    {
        return $user->is_active && Perimeter::for($user)->globalFor(Permission::ConversationsViewAll);
    }
}
