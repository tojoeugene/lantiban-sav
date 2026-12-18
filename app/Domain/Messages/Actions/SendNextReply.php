<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Events\MessageSendFailed;
use App\Domain\Messages\Events\MessageSent;
use App\Domain\Messages\Models\Message;
use App\Domain\Messages\SendThrottle;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Envoie la plus ancienne réponse en attente d'un chat (R10, Q27, Q45). Appelé
 * par `SendPendingMessages` sous le verrou du chat.
 *
 * Pas de transaction englobante : chaque écriture est validée seule, car la
 * date de tentative doit être en base avant l'appel à Telegram (INV-3). Une
 * réponse n'a qu'un appel par tentative, et une nouvelle tentative n'a lieu
 * qu'après une réponse « non acceptée » connue.
 */
class SendNextReply
{
    /** Attentes avant la 1re, 2e et 3e nouvelle tentative (Q45 §1). */
    private const BACKOFF = [5, 30, 120];

    /** Attente par défaut d'une limitation sans `retry_after` (Q45 §3). */
    private const DEFAULT_RETRY_AFTER = 5;

    public function __construct(
        private readonly TelegramClient $telegram,
        private readonly SendThrottle $throttle,
    ) {}

    /**
     * @return int|null null : plus rien à envoyer ; 0 : continuer tout de suite ; n : attendre n secondes
     */
    public function handle(int $chatId): ?int
    {
        // INV-2 : seules les réponses sortantes, jamais une note interne.
        $head = Message::query()
            ->where('telegram_chat_id', $chatId)
            ->where('direction', MessageDirection::Outgoing)
            ->where('send_status', SendStatus::Pending)
            ->orderBy('id')
            ->with(['conversation', 'replyTo', 'chat.bot'])
            ->first();

        if ($head === null) {
            return null;
        }

        $chat = $head->chat;
        $wait = $this->throttle->secondsToWait($chat->telegram_bot_id, $chat->id);

        if ($wait > 0) {
            return $wait;
        }

        if ($head->send_attempted_at !== null) {
            // Reprise après une interruption : Telegram a peut-être reçu le message (Q27).
            $this->fail($head, SendFailure::Uncertain, null, null);

            return 0;
        }

        // Lu avant la réservation : un échec de déchiffrement ne doit pas laisser
        // une réponse réservée, que la reprise lirait comme « envoi incertain ».
        $token = $chat->bot->token();

        $claimed = Message::query()
            ->whereKey($head->id)
            ->where('send_status', SendStatus::Pending)
            ->whereNull('send_attempted_at')
            ->update(['send_attempted_at' => now()]);

        if ($claimed === 0) {
            return 0;
        }

        try {
            $sent = $this->telegram->sendMessage(
                $token,
                $chat->telegram_chat_id,
                (string) $head->content,
                $head->conversation->telegram_message_thread_id,
                $head->replyTo?->telegram_message_id,
            );
        } catch (TelegramApiException $e) {
            return $this->handleFailure($head, $e);
        }

        Message::query()
            ->whereKey($head->id)
            ->where('send_status', SendStatus::Pending)
            ->update([
                'send_status' => SendStatus::Sent,
                'telegram_message_id' => $sent['message_id'],
                'telegram_date' => CarbonImmutable::createFromTimestampUTC($sent['date']),
                'error_message' => null,
                'send_failure' => null,
            ]);

        $this->throttle->forget($head->id);
        MessageSent::dispatch($head->id, $head->conversation_id);

        return 0;
    }

    /**
     * Le job est abandonné (exceptions répétées, délai dépassé) : aucune réponse
     * du chat ne doit rester `pending` sans job. Celle dont l'appel a commencé
     * est incertaine, les autres n'ont pas pu partir.
     */
    public function abandon(int $chatId): void
    {
        $pending = Message::query()
            ->where('telegram_chat_id', $chatId)
            ->where('direction', MessageDirection::Outgoing)
            ->where('send_status', SendStatus::Pending)
            ->orderBy('id')
            ->get();

        foreach ($pending as $message) {
            $this->fail($message, $message->send_attempted_at !== null ? SendFailure::Uncertain : SendFailure::Unreachable, null, null);
        }
    }

    /**
     * Le job n'a pas pu être mis en file : la réponse, déjà enregistrée, passe
     * en échec pour que « Réessayer » apparaisse.
     */
    public function abandonMessage(Message $message): void
    {
        $this->fail($message, SendFailure::Unreachable, null, null);
    }

    private function handleFailure(Message $message, TelegramApiException $e): int
    {
        if ($e->isRateLimited()) {
            // Telegram n'a rien accepté : la réponse attend, pour tous les envois du bot.
            $seconds = $e->retryAfter ?? self::DEFAULT_RETRY_AFTER;
            $this->release($message);
            $this->throttle->holdBot($message->chat->telegram_bot_id, $seconds);

            return $seconds;
        }

        if ($e->isTemporary()) {
            $this->release($message);
            $attempt = $this->throttle->countRetry($message->id);

            if ($attempt <= count(self::BACKOFF)) {
                $seconds = self::BACKOFF[$attempt - 1];
                $this->throttle->holdChat($message->chat->id, $seconds);

                return $seconds;
            }

            $this->fail($message, SendFailure::Unreachable, $e->description, $e->errorCode);

            return 0;
        }

        if ($e->isUncertain()) {
            $this->fail($message, SendFailure::Uncertain, null, $e->errorCode);

            return 0;
        }

        $this->fail($message, SendFailure::fromRefusal((int) $e->errorCode, $e->description), $e->description, $e->errorCode);

        return 0;
    }

    /**
     * Efface la date de tentative : Telegram n'a rien accepté, un nouvel appel
     * est permis (Q45 §1).
     */
    private function release(Message $message): void
    {
        Message::query()
            ->whereKey($message->id)
            ->where('send_status', SendStatus::Pending)
            ->update(['send_attempted_at' => null]);
    }

    private function fail(Message $message, SendFailure $failure, ?string $description, ?int $code): void
    {
        $updated = Message::query()
            ->whereKey($message->id)
            ->where('send_status', SendStatus::Pending)
            ->update([
                'send_status' => SendStatus::Failed,
                'send_failure' => $failure,
                'error_message' => $description,
            ]);

        $this->throttle->forget($message->id);

        if ($updated === 0) {
            return;
        }

        MessageSendFailed::dispatch($message->id, $message->conversation_id);

        // Identifiants, code et motif seulement : ni texte, ni token, ni chat Telegram (INV-4).
        Log::warning('Telegram reply failed', [
            'message_id' => $message->id,
            'code' => $code,
            'failure' => $failure->value,
        ]);
    }
}
