<?php

namespace App\Policies;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;

/**
 * Droits sur une conversation (R17) : une permission ET le périmètre de la
 * conversation (`Conversation::visibleTo`), jamais un nom de rôle (INV-1).
 */
class ConversationPolicy
{
    public function __construct(private readonly AssignmentRights $rights) {}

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

    /**
     * Créer un ticket depuis des messages de la conversation (F09, Q51 §5).
     */
    public function createTicket(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::TicketsCreate, $conversation);
    }

    /**
     * Ajouter des messages de la conversation à un ticket existant (F09, Q51 §7).
     */
    public function attachMessages(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::TicketsAttachMessages, $conversation);
    }

    /**
     * Affecter ou réaffecter (F11, Q70 §1) : conversation visible et droit sur
     * son équipe actuelle.
     */
    public function assign(User $user, Conversation $conversation): bool
    {
        return Conversation::query()->visibleTo($user)->whereKey($conversation->getKey())->exists()
            && $this->rights->canReassign($user, $conversation->team_id);
    }

    /**
     * « M'affecter » (Q61 §3) : membre de l'équipe actuelle. Le responsable en
     * place est ignoré : le second preneur reçoit le message, pas un 403.
     */
    public function selfAssign(User $user, Conversation $conversation): bool
    {
        return $this->allows($user, Permission::ConversationsSelfAssign, $conversation)
            && in_array($conversation->team_id, Perimeter::for($user)->teamIds(), true);
    }

    private function allows(User $user, Permission $permission, Conversation $conversation): bool
    {
        return $user->hasPermission($permission)
            && Conversation::query()->visibleTo($user)->whereKey($conversation->getKey())->exists();
    }
}
