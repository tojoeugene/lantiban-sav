<?php

namespace App\Domain\Messages\Enums;

/**
 * Motif d'un envoi en échec (Q45 §5). Il choisit l'indication française
 * affichée sous la réponse ; `error_message` garde la description d'origine de
 * Telegram. Non exporté en TypeScript : le texte est calculé côté serveur.
 */
enum SendFailure: string
{
    case BotBlocked = 'bot_blocked';
    case ChatNotFound = 'chat_not_found';
    case FileMissing = 'file_missing';
    case Refused = 'refused';
    case Uncertain = 'uncertain';
    case Unreachable = 'unreachable';

    /**
     * Indication française sous la réponse (Q41 §2, Q45).
     */
    public function notice(?string $description): string
    {
        return match ($this) {
            self::BotBlocked => 'Le bot ne peut plus écrire dans cette discussion.',
            self::ChatNotFound => 'Discussion introuvable sur Telegram.',
            self::FileMissing => 'Le fichier joint est introuvable. Joignez-le à une nouvelle réponse.',
            self::Refused => "Telegram a refusé l'envoi : ".($description ?? ''),
            self::Uncertain => 'Envoi incertain : vérifiez dans Telegram avant de réessayer',
            self::Unreachable => 'Telegram ne répond pas. Réessayez plus tard.',
        };
    }

    /**
     * Motif d'un refus de Telegram : 403 (bot bloqué ou retiré), 400 « chat not
     * found », sinon refus (E03-REQ-22).
     */
    public static function fromRefusal(int $code, string $description): self
    {
        if ($code === 403) {
            return self::BotBlocked;
        }

        if ($code === 400 && stripos($description, 'chat not found') !== false) {
            return self::ChatNotFound;
        }

        return self::Refused;
    }
}
