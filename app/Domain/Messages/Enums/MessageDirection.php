<?php

namespace App\Domain\Messages\Enums;

/**
 * Sens d'un message. Une note interne (`internal`) n'est jamais envoyée à
 * Telegram (INV-2). Exporté en TypeScript (AD-11).
 */
enum MessageDirection: string
{
    case Incoming = 'incoming';
    case Outgoing = 'outgoing';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Incoming => 'Entrant',
            self::Outgoing => 'Sortant',
            self::Internal => 'Note interne',
        };
    }
}
