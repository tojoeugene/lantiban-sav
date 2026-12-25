<?php

namespace App\Domain\Realtime;

/**
 * Seul endroit qui construit les noms de canaux privés (Q49 §1), sans le
 * préfixe `private-` que Echo et Reverb ajoutent. Les gabarits de
 * `routes/channels.php` en sont la contrepartie littérale.
 */
final class Channels
{
    public static function user(int $userId): string
    {
        return "user.{$userId}";
    }

    public static function conversation(int $conversationId): string
    {
        return "conversation.{$conversationId}";
    }

    public static function teamConversations(int $teamId): string
    {
        return "team.{$teamId}.conversations";
    }

    public static function teamTickets(int $teamId): string
    {
        return "team.{$teamId}.tickets";
    }

    /**
     * Lignes des conversations sans équipe, pour qui a l'accès global (Q49 §13).
     */
    public static function unrouted(): string
    {
        return 'conversations.unrouted';
    }
}
