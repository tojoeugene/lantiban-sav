<?php

namespace App\Domain\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Seul point d'appel de la Bot API (AD-6). L'adresse d'appel contient le
 * token : chaque erreur est convertie en `TelegramApiException` sans adresse,
 * sans token et sans exception précédente (INV-4).
 */
class TelegramClient
{
    private const BASE_URL = 'https://api.telegram.org';

    /**
     * Types d'updates demandés au webhook et à `getUpdates`, définis une seule
     * fois : sans cette liste, Telegram n'envoie pas `chat_member` (Q39). Il
     * ne le livre que pour les chats où le bot est administrateur.
     *
     * @var list<string>
     */
    public const ALLOWED_UPDATES = ['message', 'edited_message', 'my_chat_member', 'chat_member'];

    /**
     * @return array{id: int, is_bot?: bool, first_name?: string, username?: string}
     *
     * @throws TelegramApiException
     */
    public function getMe(#[\SensitiveParameter] string $token): array
    {
        /** @var array{id: int, is_bot?: bool, first_name?: string, username?: string} */
        return $this->call($token, 'getMe');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws TelegramApiException
     */
    public function setWebhook(#[\SensitiveParameter] string $token, string $url, #[\SensitiveParameter] string $secret): array
    {
        return $this->call($token, 'setWebhook', ['url' => $url, 'secret_token' => $secret, 'allowed_updates' => self::ALLOWED_UPDATES]);
    }

    /**
     * @return array{url?: string, last_error_date?: int, last_error_message?: string}
     *
     * @throws TelegramApiException
     */
    public function getWebhookInfo(#[\SensitiveParameter] string $token): array
    {
        /** @var array{url?: string, last_error_date?: int, last_error_message?: string} */
        return $this->call($token, 'getWebhookInfo');
    }

    /**
     * Updates en attente (développement seulement : `telegram:poll`). Telegram
     * refuse l'appel en 409 tant qu'un webhook est actif.
     *
     * @param  int|null  $offset  `update_id` du dernier update reçu + 1
     * @param  int  $timeout  secondes d'attente côté Telegram (long polling)
     * @return list<array<string, mixed>>
     *
     * @throws TelegramApiException
     */
    public function getUpdates(#[\SensitiveParameter] string $token, ?int $offset, int $timeout): array
    {
        $params = ['timeout' => $timeout, 'allowed_updates' => self::ALLOWED_UPDATES];
        if ($offset !== null) {
            $params['offset'] = $offset;
        }

        /** @var list<array<string, mixed>> */
        return $this->call($token, 'getUpdates', $params, $timeout + 10);
    }

    /**
     * Envoie un texte. Les clés facultatives ne partent que si elles sont
     * renseignées : sujet d'un groupe à sujets et message cité. Si Telegram ne
     * retrouve plus le message cité, il envoie quand même (Q41 §4).
     *
     * @return array{message_id: int, date: int}
     *
     * @throws TelegramApiException
     */
    public function sendMessage(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] int $chatId,
        #[\SensitiveParameter] string $text,
        ?int $threadId = null,
        ?int $replyToMessageId = null,
    ): array {
        $params = ['chat_id' => $chatId, 'text' => $text]
            + ($threadId !== null ? ['message_thread_id' => $threadId] : [])
            + ($replyToMessageId !== null ? ['reply_parameters' => ['message_id' => $replyToMessageId, 'allow_sending_without_reply' => true]] : []);

        $result = $this->call($token, 'sendMessage', $params);

        if (! is_int($result['message_id'] ?? null) || ! is_int($result['date'] ?? null)) {
            // Telegram a répondu « ok » sans message : l'issue est inconnue.
            throw new TelegramApiException('sendMessage', null, 'invalid response');
        }

        return ['message_id' => $result['message_id'], 'date' => $result['date']];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  int  $httpTimeout  secondes avant abandon de la requête HTTP
     * @return array<string, mixed>
     *
     * @throws TelegramApiException
     */
    private function call(#[\SensitiveParameter] string $token, string $method, #[\SensitiveParameter] array $params = [], int $httpTimeout = 10): array
    {
        try {
            $response = Http::acceptJson()
                ->timeout($httpTimeout)
                ->connectTimeout(5)
                ->post(self::BASE_URL.'/bot'.$token.'/'.$method, $params);
        } catch (ConnectionException $e) {
            // Le message de l'exception contient l'adresse (donc le token) : il
            // ne sert qu'à classer l'erreur, jamais stocké ni journalisé.
            throw new TelegramApiException($method, null, 'connection failed', notSent: self::connectionNeverEstablished($e->getMessage()));
        } catch (RequestException) {
            throw new TelegramApiException($method, null, 'connection failed');
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];

        if (! $response->successful() || ($json['ok'] ?? null) !== true) {
            $code = $json['error_code'] ?? $response->status();
            $description = $json['description'] ?? 'invalid response';

            $parameters = $json['parameters'] ?? null;
            $retryAfter = is_array($parameters) && is_int($parameters['retry_after'] ?? null) ? $parameters['retry_after'] : null;

            throw new TelegramApiException(
                $method,
                is_int($code) ? $code : $response->status(),
                is_string($description) ? $description : 'invalid response',
                $retryAfter,
            );
        }

        $result = $json['result'] ?? [];

        return is_array($result) ? $result : [];
    }

    /**
     * La connexion à Telegram n'a pas pu s'établir : adresse introuvable (6),
     * connexion refusée (7), ou délai de connexion dépassé (28). Telegram n'a
     * rien reçu (Q45 §1). Tout autre cas laisse l'issue inconnue.
     */
    private static function connectionNeverEstablished(string $curlMessage): bool
    {
        return preg_match('/^cURL error (6|7):/', $curlMessage) === 1
            || preg_match('/^cURL error 28: (Connection timed out|Resolving timed out|Failed to connect)/', $curlMessage) === 1;
    }
}
