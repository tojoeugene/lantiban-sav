<?php

namespace App\Broadcasting;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;

/**
 * Canal `conversation.{id}` : même règle que l'ouverture du fil, permission et
 * périmètre par la policy (R17, INV-1). Une conversation inconnue ou un
 * identifiant non numérique donne 403 : l'identifiant, texte libre côté client,
 * n'atteint jamais une requête ni un journal.
 */
class ConversationChannel
{
    public function join(User $user, string $conversation): bool
    {
        if (! $user->is_active || ! ctype_digit($conversation)) {
            return false;
        }

        $model = Conversation::query()->find((int) $conversation);

        return $model !== null && $user->can('view', $model);
    }
}
