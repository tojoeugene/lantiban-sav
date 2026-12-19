<?php

namespace App\Domain\Customers\Queries;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use Illuminate\Support\Collection;

/**
 * Conversations liées à une ou plusieurs identités (Q50 §5, Q54 §4) : celles où
 * l'une d'elles a écrit un message entrant, limitées au périmètre de
 * l'utilisateur (R17), les plus récentes d'abord, 50 au plus. Nul sans la
 * permission de voir les conversations : la page affiche alors une phrase
 * distincte de « aucune conversation ».
 */
class RelatedConversations
{
    public const LIMIT = 50;

    /**
     * @param  list<int>  $participantIds
     * @return Collection<int, Conversation>|null
     */
    public function handle(User $user, Perimeter $perimeter, array $participantIds): ?Collection
    {
        if (! $user->hasPermission(Permission::ConversationsView)) {
            return null;
        }

        if ($participantIds === []) {
            return new Collection;
        }

        return Conversation::query()
            ->visibleTo($user, $perimeter)
            ->writtenBy($participantIds)
            ->with(['chat.participant', 'team:id,name', 'assignedUser:id,name'])
            ->orderByRaw('conversations.last_message_at DESC NULLS LAST')
            ->orderByDesc('conversations.id')
            ->limit(self::LIMIT)
            ->get();
    }
}
