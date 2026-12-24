<?php

namespace App\Domain\Tickets\Enums;

/**
 * Statut d'un ticket, `new` par défaut (R15). Exporté en TypeScript (AD-11).
 */
enum TicketStatus: string
{
    case New = 'new';
    case Open = 'open';
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Closed = 'closed';

    /**
     * Statuts « ouverts » : nouveau, ouvert, en attente (Q01, F17, Q59).
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::New, self::Open, self::Pending];
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::Open => 'Ouvert',
            self::Pending => 'En attente',
            self::Resolved => 'Résolu',
            self::Closed => 'Fermé',
        };
    }
}
