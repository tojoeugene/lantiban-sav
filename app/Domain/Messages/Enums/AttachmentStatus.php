<?php

namespace App\Domain\Messages\Enums;

/**
 * Statut d'une pièce jointe (docs/04). À la réception, seul `pending` est
 * écrit ; les autres statuts relèvent du téléchargement (Lot 3, R29). Exporté
 * en TypeScript (AD-11).
 */
enum AttachmentStatus: string
{
    case Pending = 'pending';
    case Stored = 'stored';
    case TooLarge = 'too_large';
    case Unsupported = 'unsupported';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Stored => 'Enregistré',
            self::TooLarge => 'Trop volumineux',
            self::Unsupported => 'Non pris en charge',
            self::Failed => 'Échec',
        };
    }
}
