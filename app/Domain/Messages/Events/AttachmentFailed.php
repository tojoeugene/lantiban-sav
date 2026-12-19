<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fichier reçu définitivement non récupéré : `failed` ou `too_large` (AD-4).
 * Identifiants seulement : aucun nom ni message d'erreur (AD-5). Sans listener
 * avant le temps réel (story 3.6).
 */
class AttachmentFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $attachmentId,
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
