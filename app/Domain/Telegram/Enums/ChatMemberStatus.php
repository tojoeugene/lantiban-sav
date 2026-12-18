<?php

namespace App\Domain\Telegram\Enums;

/**
 * Statut d'un membre dans un chat, repris de Telegram (docs/04,
 * `telegram_chat_members.status`, Q39 §3). Exporté en TypeScript (AD-11).
 */
enum ChatMemberStatus: string
{
    case Creator = 'creator';
    case Administrator = 'administrator';
    case Member = 'member';
    case Restricted = 'restricted';
    case Left = 'left';
    case Kicked = 'kicked';

    public function label(): string
    {
        return match ($this) {
            self::Creator => 'Propriétaire',
            self::Administrator => 'Administrateur',
            self::Member => 'Membre',
            self::Restricted => 'Restreint',
            self::Left => 'Parti',
            self::Kicked => 'Exclu',
        };
    }
}
