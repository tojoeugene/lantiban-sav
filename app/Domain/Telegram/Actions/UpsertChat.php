<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;

/**
 * Retrouve ou crée le chat d'un bot par son identifiant Telegram, et
 * rafraîchit son type, son titre et son `username`.
 */
class UpsertChat
{
    /**
     * @param  array<string, mixed>  $chat  objet `chat` de Telegram
     */
    public function handle(TelegramBot $bot, array $chat): TelegramChat
    {
        $id = $chat['id'] ?? null;
        $type = is_string($chat['type'] ?? null) ? ChatType::tryFrom($chat['type']) : null;

        if (! is_int($id) || $type === null) {
            throw new MalformedUpdate('chat.id or chat.type missing');
        }

        TelegramChat::query()->upsert([[
            'telegram_bot_id' => $bot->id,
            'telegram_chat_id' => $id,
            'type' => $type->value,
            'title' => is_string($chat['title'] ?? null) ? $chat['title'] : null,
            'username' => is_string($chat['username'] ?? null) ? $chat['username'] : null,
            'is_forum' => (bool) ($chat['is_forum'] ?? false),
        ]], ['telegram_bot_id', 'telegram_chat_id'], ['type', 'title', 'username', 'is_forum']);

        return TelegramChat::query()
            ->where('telegram_bot_id', $bot->id)
            ->where('telegram_chat_id', $id)
            ->firstOrFail();
    }
}
