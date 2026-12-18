<?php

namespace App\Domain\Telegram;

use App\Domain\Telegram\Enums\ChatType;

/**
 * Lecture d'un objet `message` de Telegram : message de service, sujet et nom
 * du sujet (Q39). Fonctions pures sur le tableau décodé ; rien n'est écrit ni
 * journalisé.
 */
final class TelegramMessage
{
    /**
     * Champs de premier niveau qui font d'un message un message de service
     * (Q39 §6) : liste fermée, dans tous les types de chats, tenue ici et
     * complétée quand Telegram ajoute un champ de service.
     *
     * @var list<string>
     */
    public const SERVICE_KEYS = [
        'new_chat_members',
        'left_chat_member',
        'new_chat_title',
        'new_chat_photo',
        'delete_chat_photo',
        'group_chat_created',
        'supergroup_chat_created',
        'channel_chat_created',
        'message_auto_delete_timer_changed',
        'migrate_to_chat_id',
        'migrate_from_chat_id',
        'pinned_message',
        'forum_topic_created',
        'forum_topic_edited',
        'forum_topic_closed',
        'forum_topic_reopened',
        'general_forum_topic_hidden',
        'general_forum_topic_unhidden',
        'video_chat_scheduled',
        'video_chat_started',
        'video_chat_ended',
        'video_chat_participants_invited',
        'write_access_allowed',
        'boost_added',
        'chat_background_set',
        'giveaway_created',
        'giveaway_completed',
        'giveaway_winners',
        'proximity_alert_triggered',
        'paid_message_price_changed',
        'direct_message_price_changed',
        'checklist_tasks_done',
        'checklist_tasks_added',
        'users_shared',
        'chat_shared',
        'connected_website',
        'successful_payment',
        'refunded_payment',
        'web_app_data',
        'passport_data',
        'gift',
        'unique_gift',
        'gift_upgrade_sent',
        'suggested_post_approved',
        'suggested_post_approval_failed',
        'suggested_post_declined',
        'suggested_post_paid',
        'suggested_post_refunded',
    ];

    /**
     * Un message qui porte du texte est un message, même avec un champ de
     * service : Telegram ne mêle pas les deux, et un texte ne doit jamais se
     * perdre (Q39 §6).
     *
     * @param  array<string, mixed>  $message
     */
    public static function isService(array $message): bool
    {
        if (is_string($message['text'] ?? null)) {
            return false;
        }

        foreach (self::SERVICE_KEYS as $key) {
            if (array_key_exists($key, $message)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sujet du message : seulement dans un supergroupe à sujets, pour un
     * message que Telegram marque comme message de sujet (Q39 §1). Sinon le
     * `message_thread_id` est ignoré (fils de réponses, sujet « Général »).
     *
     * @param  array<string, mixed>  $message
     */
    public static function topicThreadId(array $message): ?int
    {
        $chat = $message['chat'] ?? null;
        $threadId = $message['message_thread_id'] ?? null;

        if (! is_array($chat)
            || ($chat['type'] ?? null) !== ChatType::Supergroup->value
            || ($chat['is_forum'] ?? null) !== true
            || ($message['is_topic_message'] ?? null) !== true
            || ! is_int($threadId)) {
            return null;
        }

        return $threadId;
    }

    /**
     * Nom d'origine du sujet, lu dans le message de création que Telegram cite
     * dans les messages du sujet (Q36, Q39 §2).
     *
     * @param  array<string, mixed>  $message
     */
    public static function quotedTopicName(array $message): ?string
    {
        $reply = $message['reply_to_message'] ?? null;
        $threadId = $message['message_thread_id'] ?? null;

        if (! is_array($reply) || ! is_int($threadId) || ($reply['message_id'] ?? null) !== $threadId) {
            return null;
        }

        $created = $reply['forum_topic_created'] ?? null;
        $name = is_array($created) ? ($created['name'] ?? null) : null;

        return is_string($name) ? $name : null;
    }
}
