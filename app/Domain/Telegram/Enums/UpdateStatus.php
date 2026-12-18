<?php

namespace App\Domain\Telegram\Enums;

/**
 * Cycle de vie d'un update brut (docs/04, `telegram_updates.status`).
 * `ignored` : update hors V1 ou pas encore traité (Q11). Exporté en
 * TypeScript (AD-11).
 */
enum UpdateStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case Failed = 'failed';
    case Ignored = 'ignored';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Reçu',
            self::Processed => 'Traité',
            self::Failed => 'En échec',
            self::Ignored => 'Ignoré',
        };
    }
}
