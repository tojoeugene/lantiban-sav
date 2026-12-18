<?php

namespace App\Jobs\Telegram;

use App\Domain\Conversations\Actions\RecordTopicName;
use App\Domain\Messages\Actions\RecordEditedMessage;
use App\Domain\Messages\Actions\RecordIncomingMessage;
use App\Domain\Telegram\Actions\RecordChatMember;
use App\Domain\Telegram\Actions\UpsertChat;
use App\Domain\Telegram\Actions\UpsertParticipant;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Exceptions\UpdateFailed;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Domain\Telegram\TelegramMessage;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Point d'entrée de la réception, comme les contrôleurs : il appelle les
 * actions de Telegram, de Conversations et de Messages. Traite un update
 * enregistré (AD-9), dans une seule transaction sous un verrou par chat :
 * - un message privé, de groupe ou de sujet crée ou met à jour participant,
 *   chat, membre, conversation, message et, s'il porte un fichier, sa pièce
 *   jointe `pending` (Q40) ;
 * - un message modifié met à jour le contenu et la date de modification du
 *   message enregistré ; d'un original inconnu il fait un message entrant
 *   (Q35, Q40) ;
 * - un message de service (arrivée, départ, sujet…) ne met à jour que le chat,
 *   ses membres ou le nom du sujet, sans message ni non-lu (Q39) ;
 * - `my_chat_member` et `chat_member` mettent à jour le statut et les dates du
 *   membre, sans toucher à la conversation (Q34) ;
 * - tout autre type est marqué `ignored`.
 * Après 3 échecs l'update reste en base, `failed`, avec une erreur sans
 * contenu (INV-4).
 */
class ProcessUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public int $timeout = 60;

    public function __construct(public readonly int $updateId)
    {
        $this->onQueue('telegram-inbound');
    }

    public function handle(
        UpsertParticipant $participants,
        UpsertChat $chats,
        RecordIncomingMessage $messages,
        RecordChatMember $members,
        RecordTopicName $topics,
        RecordEditedMessage $edits,
    ): void {
        try {
            // Hors transaction : le compteur de tentatives survit aux annulations.
            TelegramUpdate::query()
                ->whereKey($this->updateId)
                ->where('status', UpdateStatus::Received)
                ->increment('attempts');

            $update = TelegramUpdate::query()->findOrFail($this->updateId);

            if ($update->status !== UpdateStatus::Received) {
                return;
            }

            match ($update->update_type) {
                'message', 'edited_message' => $this->handleMessage($update, $update->update_type, $participants, $chats, $messages, $members, $topics, $edits),
                'my_chat_member', 'chat_member' => $this->handleMemberUpdate($update, $update->update_type, $participants, $chats, $members),
                // Callbacks, messages de canal et types inconnus.
                default => $this->ignore($update),
            };
        } catch (Throwable $e) {
            // Ni charge utile ni liaisons SQL dans le journal du worker ni dans
            // `failed_jobs` (INV-4).
            throw UpdateFailed::from($e);
        }
    }

    /**
     * `message` et `edited_message` : même traitement, la clé de l'update donne
     * l'objet à lire. Un message modifié exige en plus `edit_date` (Q40).
     */
    private function handleMessage(
        TelegramUpdate $update,
        string $key,
        UpsertParticipant $participants,
        UpsertChat $chats,
        RecordIncomingMessage $messages,
        RecordChatMember $members,
        RecordTopicName $topics,
        RecordEditedMessage $edits,
    ): void {
        $message = $update->payload[$key] ?? null;
        $isEdit = $key === 'edited_message';

        if (! is_array($message)) {
            $this->ignore($update);

            return;
        }

        if (! is_array($message['chat'] ?? null)) {
            throw new MalformedUpdate("{$key}.chat missing");
        }

        $chatType = is_string($message['chat']['type'] ?? null) ? ChatType::tryFrom($message['chat']['type']) : null;

        if ($chatType === null || $chatType === ChatType::Channel) {
            // Canaux (Q11) et types de chats inconnus.
            $this->ignore($update);

            return;
        }

        foreach ($isEdit ? ['message_id', 'date', 'edit_date'] : ['message_id', 'date'] as $field) {
            if (! is_int($message[$field] ?? null)) {
                throw new MalformedUpdate("{$key}.{$field} missing");
            }
        }
        if (! is_int($message['chat']['id'] ?? null)) {
            throw new MalformedUpdate("{$key}.chat missing");
        }

        $isService = TelegramMessage::isService($message);

        if (! $isService && (! is_array($message['from'] ?? null) || ! is_int($message['from']['id'] ?? null))) {
            throw new MalformedUpdate("{$key}.from missing");
        }

        if ($isService && $isEdit) {
            // Une modification qui porte un message de service ne change rien (Q40 §5).
            $this->inChatTransaction($update, $message['chat']['id'], function (): void {});

            return;
        }

        $bot = $update->bot;
        $date = CarbonImmutable::createFromTimestampUTC($message['date']);
        $threadId = TelegramMessage::topicThreadId($message);

        $this->inChatTransaction($update, $message['chat']['id'], function (TelegramUpdate $current) use ($bot, $key, $isEdit, $message, $isService, $date, $threadId, $participants, $chats, $messages, $members, $topics, $edits): void {
            $chat = $chats->handle($bot, $message['chat']);

            if ($isService) {
                // Ordre stable par identifiant Telegram : deux updates qui touchent les
                // mêmes participants verrouillent leurs lignes dans le même ordre.
                $events = [];
                foreach (['new_chat_members' => true, 'left_chat_member' => false] as $serviceKey => $present) {
                    foreach ($this->serviceUsers($message, $serviceKey) as $user) {
                        $events[] = [$user, $present];
                    }
                }
                usort($events, fn (array $a, array $b): int => $a[0]['id'] <=> $b[0]['id']);

                foreach ($events as [$user, $present]) {
                    $members->status(
                        $chat,
                        $participants->handle($user),
                        $present ? ChatMemberStatus::Member : ChatMemberStatus::Left,
                        $present,
                        $date,
                        onlyIfNewer: true,
                    );
                }

                foreach (['forum_topic_created', 'forum_topic_edited'] as $topicKey) {
                    $name = is_array($message[$topicKey] ?? null) ? ($message[$topicKey]['name'] ?? null) : null;

                    if ($threadId !== null && is_string($name)) {
                        $topics->handle($bot, $chat, $threadId, $name);
                    }
                }

                return;
            }

            $sender = $participants->handle($message['from']);

            if ($chat->type !== ChatType::Private) {
                $members->writer($chat, $sender, $date);
            }

            $raw = $this->rawMessage($current, $key);

            if ($isEdit) {
                $edits->handle($bot, $chat, $sender, $message, $raw, $threadId);
            } else {
                $messages->handle($bot, $chat, $sender, $message, $raw, $threadId);
            }

            $quotedName = TelegramMessage::quotedTopicName($message);

            if ($threadId !== null && $quotedName !== null) {
                $topics->handle($bot, $chat, $threadId, $quotedName, onlyIfUnknown: true);
            }
        });
    }

    /**
     * `my_chat_member` (le bot) et `chat_member` (les autres membres) : même
     * règle, la clé de l'update donne l'objet à lire (Q39 §3-4).
     */
    private function handleMemberUpdate(
        TelegramUpdate $update,
        string $key,
        UpsertParticipant $participants,
        UpsertChat $chats,
        RecordChatMember $members,
    ): void {
        $data = $update->payload[$key] ?? null;

        if (! is_array($data)) {
            throw new MalformedUpdate("{$key} missing");
        }
        if (! is_array($data['chat'] ?? null)) {
            throw new MalformedUpdate("{$key}.chat missing");
        }

        $chatType = is_string($data['chat']['type'] ?? null) ? ChatType::tryFrom($data['chat']['type']) : null;

        if ($chatType === null || $chatType === ChatType::Channel) {
            // Canaux (Q11) et types de chats inconnus, comme pour un message.
            $this->ignore($update);

            return;
        }

        if (! is_int($data['chat']['id'] ?? null)) {
            throw new MalformedUpdate("{$key}.chat missing");
        }
        if (! is_int($data['date'] ?? null)) {
            throw new MalformedUpdate("{$key}.date missing");
        }

        $member = $data['new_chat_member'] ?? null;

        if (! is_array($member)
            || ! is_array($member['user'] ?? null)
            || ! is_int($member['user']['id'] ?? null)
            || ! is_string($member['status'] ?? null)) {
            throw new MalformedUpdate("{$key}.new_chat_member missing");
        }

        $status = ChatMemberStatus::tryFrom($member['status']);

        if ($status === null) {
            throw new MalformedUpdate("{$key}.new_chat_member.status unknown");
        }

        // Présent sauf parti, exclu, ou restreint sans être membre.
        $present = ! in_array($status, [ChatMemberStatus::Left, ChatMemberStatus::Kicked], true)
            && ! ($status === ChatMemberStatus::Restricted && ($member['is_member'] ?? null) === false);
        $date = CarbonImmutable::createFromTimestampUTC($data['date']);
        $bot = $update->bot;

        $this->inChatTransaction($update, $data['chat']['id'], function () use ($bot, $data, $member, $status, $present, $date, $participants, $chats, $members): void {
            $chat = $chats->handle($bot, $data['chat']);

            $members->status($chat, $participants->handle($member['user']), $status, $present, $date);
        });
    }

    /**
     * Utilisateurs d'un message de service d'arrivée (liste) ou de départ
     * (objet unique), `id` entier vérifié.
     *
     * @param  array<string, mixed>  $message
     * @return list<array<string, mixed>>
     */
    private function serviceUsers(array $message, string $key): array
    {
        if (! array_key_exists($key, $message)) {
            return [];
        }

        $users = $key === 'new_chat_members' ? $message[$key] : [$message[$key]];

        if (! is_array($users)) {
            throw new MalformedUpdate("message.{$key} missing");
        }

        foreach ($users as $user) {
            if (! is_array($user) || ! is_int($user['id'] ?? null)) {
                throw new MalformedUpdate("message.{$key} missing");
            }
        }

        return array_values($users);
    }

    /**
     * Verrou par chat, transaction, relecture de l'update sous verrou, puis
     * marque `processed`. `block()` attend le verrou au lieu de relâcher le job,
     * ce qui consommerait une des 3 tentatives (AD-9).
     *
     * @param  Closure(TelegramUpdate): void  $work
     */
    private function inChatTransaction(TelegramUpdate $update, int $telegramChatId, Closure $work): void
    {
        $lockKey = "telegram:chat:{$update->telegram_bot_id}:{$telegramChatId}";

        Cache::lock($lockKey, 60)->block(10, function () use ($update, $work): void {
            DB::transaction(function () use ($update, $work): void {
                $current = TelegramUpdate::query()->lockForUpdate()->findOrFail($update->id);

                if ($current->status !== UpdateStatus::Received) {
                    return;
                }

                $work($current);

                $current->forceFill([
                    'status' => UpdateStatus::Processed,
                    'processed_at' => now(),
                    'error_message' => null,
                ])->save();
            });
        });
    }

    private function ignore(TelegramUpdate $update): void
    {
        $update->forceFill([
            'status' => UpdateStatus::Ignored,
            'processed_at' => now(),
        ])->save();
    }

    /**
     * Objet `message` ou `edited_message` en JSON tel que stocké : relu en objets
     * (pas en tableaux) pour que `{}` ne devienne pas `[]`.
     */
    private function rawMessage(TelegramUpdate $update, string $key): ?string
    {
        $payload = json_decode((string) $update->getRawOriginal('payload'));

        return is_object($payload) && isset($payload->{$key})
            ? json_encode($payload->{$key}, JSON_THROW_ON_ERROR)
            : null;
    }

    public function failed(Throwable $e): void
    {
        TelegramUpdate::query()->whereKey($this->updateId)->where('status', UpdateStatus::Received)->update([
            'status' => UpdateStatus::Failed,
            'error_message' => $e->getMessage(),
        ]);

        Log::warning('Telegram update failed', [
            'telegram_update_id' => $this->updateId,
            'telegram_bot_id' => TelegramUpdate::query()->whereKey($this->updateId)->value('telegram_bot_id'),
        ]);
    }
}
