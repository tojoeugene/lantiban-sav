<?php

namespace App\Domain\Tickets\Enums;

/**
 * Priorité d'un ticket, `normal` par défaut (R15). Distincte de la priorité
 * d'une conversation (R25) : les deux règles peuvent diverger. Exportée en
 * TypeScript (AD-11).
 */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Basse',
            self::Normal => 'Normale',
            self::High => 'Haute',
            self::Urgent => 'Urgente',
        };
    }
}
