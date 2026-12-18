<?php

namespace App\Domain\Messages\Enums;

/**
 * Statut d'envoi d'une réponse (R10) : elle reste `pending` jusqu'à la réponse
 * positive de Telegram. Exporté en TypeScript (AD-11).
 */
enum SendStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Envoi en cours…',
            self::Sent => 'Envoyé',
            self::Failed => "Échec de l'envoi",
        };
    }
}
