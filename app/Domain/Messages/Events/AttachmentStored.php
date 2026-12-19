<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fichier reçu récupéré et stocké (AD-4). Identifiants seulement : aucun nom
 * ni contenu (AD-5). Sans listener avant le temps réel (story 3.6).
 */
class AttachmentStored implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $attachmentId,
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
