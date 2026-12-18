<?php

namespace App\Domain\Conversations\Actions;

use App\Domain\Conversations\Models\Conversation;

/**
 * Remet à zéro le compteur de non-lus d'une conversation à son ouverture
 * (R27). Une seule instruction, sans verrou, sans historique ni événement.
 */
class MarkConversationRead
{
    public function handle(Conversation $conversation): void
    {
        Conversation::query()
            ->whereKey($conversation->getKey())
            ->where('unread_count', '>', 0)
            ->toBase() // lire n'est pas modifier : `updated_at` ne bouge pas
            ->update(['unread_count' => 0]);

        $conversation->unread_count = 0;
        $conversation->syncOriginalAttribute('unread_count');
    }
}
