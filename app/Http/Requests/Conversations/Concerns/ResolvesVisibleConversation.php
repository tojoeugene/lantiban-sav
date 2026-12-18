<?php

namespace App\Http\Requests\Conversations\Concerns;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;

/**
 * Résout la conversation de la route dans le périmètre de l'utilisateur
 * (404 hors périmètre), avant la politique et la validation (INV-1).
 */
trait ResolvesVisibleConversation
{
    private ?Conversation $resolved = null;

    public function conversation(): Conversation
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $this->resolved ??= Conversation::query()
            ->visibleTo($user)
            ->findOrFail((string) $this->route('conversation'));
    }
}
