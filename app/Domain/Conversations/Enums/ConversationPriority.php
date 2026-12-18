<?php

namespace App\Domain\Conversations\Enums;

/**
 * Priorité d'une conversation, `normal` par défaut (R25). Exporté en
 * TypeScript (AD-11).
 */
enum ConversationPriority: string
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
