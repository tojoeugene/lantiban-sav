<?php

namespace App\Domain\Conversations\Enums;

use App\Domain\Telegram\Enums\ChatType;

/**
 * Nature d'une conversation affichée : privée, ou de groupe (groupe et
 * supergroupe). Un canal n'a jamais de conversation. Exporté en TypeScript
 * (AD-11).
 */
enum ConversationKind: string
{
    case Private = 'private';
    case Group = 'group';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Privé',
            self::Group => 'Groupe',
        };
    }

    public static function fromChatType(ChatType $type): self
    {
        return $type === ChatType::Private ? self::Private : self::Group;
    }

    /**
     * Types de chat Telegram qui donnent cette nature.
     *
     * @return list<ChatType>
     */
    public function chatTypes(): array
    {
        return match ($this) {
            self::Private => [ChatType::Private],
            self::Group => [ChatType::Group, ChatType::Supergroup],
        };
    }
}
