<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Note interne enregistrée (AD-4). Identifiants seulement : jamais le texte de
 * la note (AD-5). Sans listener avant le temps réel (story 3.6).
 */
class NoteAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
