<?php

namespace App\Domain\Telegram\Enums;

/**
 * Type d'une discussion Telegram (docs/04, `telegram_chats.type`). Exporté en
 * TypeScript (AD-11).
 */
enum ChatType: string
{
    case Private = 'private';
    case Group = 'group';
    case Supergroup = 'supergroup';
    case Channel = 'channel';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Privé',
            self::Group => 'Groupe',
            self::Supergroup => 'Supergroupe',
            self::Channel => 'Canal',
        };
    }
}
