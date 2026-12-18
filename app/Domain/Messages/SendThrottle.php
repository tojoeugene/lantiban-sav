<?php

namespace App\Domain\Messages;

use Illuminate\Support\Facades\Cache;

/**
 * Portes d'attente de l'envoi des réponses (Q45 §1, §3) et compteur de
 * nouvelles tentatives. Tout vit dans le cache : aucune colonne de plus.
 * - une limitation (429) retient tous les envois du bot ;
 * - une erreur temporaire retient les envois du chat (ordre, R10).
 */
class SendThrottle
{
    /** Secondes de marge gardées au-delà de l'attente : la clé ne disparaît pas avant elle. */
    private const MARGIN = 60;

    /** Durée de vie du compteur de nouvelles tentatives d'une réponse. */
    private const RETRY_TTL = 86_400;

    /**
     * Secondes à attendre avant le prochain appel pour ce bot et ce chat, ou 0.
     */
    public function secondsToWait(int $botId, int $chatId): int
    {
        $until = max(
            (int) Cache::get($this->botKey($botId), 0),
            (int) Cache::get($this->chatKey($chatId), 0),
        );

        return max(0, $until - now()->getTimestamp());
    }

    public function holdBot(int $botId, int $seconds): void
    {
        $this->hold($this->botKey($botId), $seconds);
    }

    public function holdChat(int $chatId, int $seconds): void
    {
        $this->hold($this->chatKey($chatId), $seconds);
    }

    /**
     * Compte une nouvelle tentative de la réponse et donne son rang (1, 2, 3…).
     */
    public function countRetry(int $messageId): int
    {
        $key = $this->retryKey($messageId);

        Cache::add($key, 0, self::RETRY_TTL);

        return (int) Cache::increment($key);
    }

    public function forget(int $messageId): void
    {
        Cache::forget($this->retryKey($messageId));
    }

    private function hold(string $key, int $seconds): void
    {
        Cache::put($key, now()->getTimestamp() + $seconds, $seconds + self::MARGIN);
    }

    private function botKey(int $botId): string
    {
        return "telegram:outbound:bot:{$botId}:until";
    }

    private function chatKey(int $chatId): string
    {
        return "telegram:outbound:chat:{$chatId}:until";
    }

    private function retryKey(int $messageId): string
    {
        return "telegram:outbound:message:{$messageId}:retries";
    }
}
