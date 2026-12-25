<?php

namespace App\Domain\Mentions\Enums;

/**
 * Nature d'une mention (R18) : un compte de l'application, ou un participant
 * Telegram.
 */
enum MentionType: string
{
    case Internal = 'internal';
    case Telegram = 'telegram';
}
