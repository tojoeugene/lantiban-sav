<?php

namespace App\Domain\Conversations\Actions;

use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;

/**
 * Enregistre le nom d'un sujet sur sa conversation, qu'elle existe ou non
 * encore (Q36, Q39 §2). Ne touche ni au statut, ni aux non-lus, ni aux dates
 * de messages : un message de service n'est pas un message.
 */
class RecordTopicName
{
    public function __construct(private readonly FindOrCreateConversation $conversations) {}

    /**
     * @param  bool  $onlyIfUnknown  vrai pour un nom lu dans le message de création cité, qui garde
     *                               le nom d'origine et ne remplit qu'un nom encore inconnu
     */
    public function handle(TelegramBot $bot, TelegramChat $chat, int $threadId, string $name, bool $onlyIfUnknown = false): void
    {
        $name = trim($name);

        if ($name === '') {
            return;
        }

        $conversation = $this->conversations->handle($bot, $chat, $threadId);

        if ($onlyIfUnknown && $conversation->topic_name !== null) {
            return;
        }

        $conversation->topic_name = $name;
        $conversation->save();
    }
}
