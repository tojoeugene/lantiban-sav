<?php

namespace App\Domain\Conversations\Enums;

/**
 * Statut d'une conversation (R25). Exporté en TypeScript (AD-11).
 */
enum ConversationStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Ouverte',
            self::Closed => 'Fermée',
        };
    }
}
