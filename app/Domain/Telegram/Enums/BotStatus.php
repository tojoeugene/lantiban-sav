<?php

namespace App\Domain\Telegram\Enums;

/**
 * État opérationnel d'un bot, résultat de la dernière déclaration ou
 * vérification (E02-REQ-07, Q37). Défini une seule fois, exporté en
 * TypeScript (AD-11).
 */
enum BotStatus: string
{
    case Connected = 'connected';
    case WebhookError = 'webhook_error';
    case TokenRejected = 'token_rejected';
    case WebhookNotConfigured = 'webhook_not_configured';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Connecté · webhook actif',
            self::WebhookError => 'Webhook non joignable depuis Telegram',
            self::TokenRejected => 'Token refusé par Telegram',
            self::WebhookNotConfigured => 'Webhook non configuré',
        };
    }
}
