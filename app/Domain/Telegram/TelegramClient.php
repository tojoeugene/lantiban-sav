<?php

namespace App\Domain\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use LogicException;
use Throwable;

/**
 * Seul point d'appel de la Bot API (AD-6). L'adresse d'appel contient le
 * token : chaque erreur est convertie en `TelegramApiException` sans adresse,
 * sans token et sans exception précédente (INV-4).
 */
class TelegramClient
{
    private const BASE_URL = 'https://api.telegram.org';

    /** Attente de la réponse de Telegram à l'envoi d'un fichier, en secondes (Q48 §5). */
    private const UPLOAD_TIMEOUT_SECONDS = 60;

    /** Durée maximale d'un téléchargement, en secondes (le job a 80 s). */
    private const DOWNLOAD_DEADLINE_SECONDS = 55;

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
     * renseignées : sujet d'un groupe à sujets, message cité et entités des
     * mentions (Q75). Si Telegram ne retrouve plus le message cité, il envoie
     * quand même (Q41 §4).
     *
     * @param  list<array<string, mixed>>  $entities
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
        #[\SensitiveParameter] array $entities = [],
    ): array {
        $params = ['chat_id' => $chatId, 'text' => $text]
            + ($threadId !== null ? ['message_thread_id' => $threadId] : [])
            + ($replyToMessageId !== null ? ['reply_parameters' => ['message_id' => $replyToMessageId, 'allow_sending_without_reply' => true]] : [])
            + ($entities !== [] ? ['entities' => $entities] : []);

        $result = $this->call($token, 'sendMessage', $params);

        if (! is_int($result['message_id'] ?? null) || ! is_int($result['date'] ?? null)) {
            // Telegram a répondu « ok » sans message : l'issue est inconnue.
            throw new TelegramApiException('sendMessage', null, 'invalid response');
        }

        return ['message_id' => $result['message_id'], 'date' => $result['date']];
    }

    /**
     * Envoie une image comme photo (Q48 §4). Le fichier se lit en flux ; la
     * légende ne part que si elle est renseignée.
     *
     * @param  resource  $file  flux du fichier, ouvert en lecture
     * @param  list<array<string, mixed>>  $entities  mentions de la légende (Q75)
     * @return array{message_id: int, date: int, file_id: string|null}
     *
     * @throws TelegramApiException
     */
    public function sendPhoto(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] int $chatId,
        #[\SensitiveParameter] $file,
        #[\SensitiveParameter] string $filename,
        #[\SensitiveParameter] ?string $caption = null,
        ?int $threadId = null,
        ?int $replyToMessageId = null,
        #[\SensitiveParameter] array $entities = [],
    ): array {
        return $this->sendFile('sendPhoto', 'photo', $token, $chatId, $file, $filename, $caption, $threadId, $replyToMessageId, $entities);
    }

    /**
     * Envoie un fichier comme document, sans que Telegram le convertisse en
     * vidéo ou en GIF (Q48 §4).
     *
     * @param  resource  $file  flux du fichier, ouvert en lecture
     * @param  list<array<string, mixed>>  $entities  mentions de la légende (Q75)
     * @return array{message_id: int, date: int, file_id: string|null}
     *
     * @throws TelegramApiException
     */
    public function sendDocument(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] int $chatId,
        #[\SensitiveParameter] $file,
        #[\SensitiveParameter] string $filename,
        #[\SensitiveParameter] ?string $caption = null,
        ?int $threadId = null,
        ?int $replyToMessageId = null,
        #[\SensitiveParameter] array $entities = [],
    ): array {
        return $this->sendFile('sendDocument', 'document', $token, $chatId, $file, $filename, $caption, $threadId, $replyToMessageId, $entities);
    }

    /**
     * @param  resource  $file
     * @param  list<array<string, mixed>>  $entities
     * @return array{message_id: int, date: int, file_id: string|null}
     *
     * @throws TelegramApiException
     */
    private function sendFile(
        string $method,
        string $field,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] int $chatId,
        #[\SensitiveParameter] $file,
        #[\SensitiveParameter] string $filename,
        #[\SensitiveParameter] ?string $caption,
        ?int $threadId,
        ?int $replyToMessageId,
        #[\SensitiveParameter] array $entities,
    ): array {
        // Un corps multipart n'a que des valeurs textuelles : jamais de tableau,
        // que Laravel prendrait pour la définition d'une partie.
        $params = ['chat_id' => (string) $chatId]
            + ($caption !== null && $caption !== '' ? ['caption' => $caption] : [])
            + ($caption !== null && $caption !== '' && $entities !== [] ? ['caption_entities' => json_encode($entities, JSON_THROW_ON_ERROR)] : [])
            + ($threadId !== null ? ['message_thread_id' => (string) $threadId] : [])
            + ($replyToMessageId !== null ? ['reply_parameters' => json_encode(['message_id' => $replyToMessageId, 'allow_sending_without_reply' => true], JSON_THROW_ON_ERROR)] : [])
            + ($method === 'sendDocument' ? ['disable_content_type_detection' => 'true'] : []);

        $result = $this->call($token, $method, $params, self::UPLOAD_TIMEOUT_SECONDS, ['field' => $field, 'contents' => $file, 'filename' => $filename]);

        if (! is_int($result['message_id'] ?? null) || ! is_int($result['date'] ?? null)) {
            // Telegram a répondu « ok » sans message : l'issue est inconnue.
            throw new TelegramApiException($method, null, 'invalid response');
        }

        return ['message_id' => $result['message_id'], 'date' => $result['date'], 'file_id' => self::sentFileId($result)];
    }

    /**
     * Identifiant du fichier envoyé : pour une photo, celui de la plus grande
     * taille (à égalité, la dernière) ; sinon le premier trouvé parmi les types
     * que Telegram peut rendre. Absent n'est pas une erreur.
     *
     * @param  array<string, mixed>  $result
     */
    private static function sentFileId(array $result): ?string
    {
        $photos = $result['photo'] ?? null;

        if (is_array($photos)) {
            $best = null;
            $bestArea = -1;

            foreach ($photos as $size) {
                if (! is_array($size) || ! is_string($size['file_id'] ?? null)) {
                    continue;
                }

                $area = (is_int($size['width'] ?? null) ? $size['width'] : 0) * (is_int($size['height'] ?? null) ? $size['height'] : 0);

                if ($area >= $bestArea) {
                    $best = $size['file_id'];
                    $bestArea = $area;
                }
            }

            return $best;
        }

        foreach (['document', 'animation', 'video', 'audio'] as $key) {
            $media = $result[$key] ?? null;

            if (is_array($media) && is_string($media['file_id'] ?? null)) {
                return $media['file_id'];
            }
        }

        return null;
    }

    /**
     * Référence de téléchargement d'un fichier reçu : chemin chez Telegram et,
     * s'il est connu, taille en octets. Le chemin entre dans l'adresse de
     * téléchargement (donc avec le token) : il ne sort jamais de ce client.
     *
     * @return array{file_path: string, file_size: int|null}
     *
     * @throws TelegramApiException
     */
    public function getFile(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $fileId): array
    {
        $result = $this->call($token, 'getFile', ['file_id' => $fileId]);

        $path = $result['file_path'] ?? null;

        // Le chemin sert à construire une adresse : rien d'autre que des
        // caractères de chemin, et jamais de remontée de dossier.
        if (! is_string($path) || preg_match('#^[A-Za-z0-9_./-]+$#', $path) !== 1 || str_contains($path, '..')) {
            throw new TelegramApiException('getFile', null, 'invalid response');
        }

        $size = $result['file_size'] ?? null;

        return ['file_path' => $path, 'file_size' => is_int($size) ? $size : null];
    }

    /**
     * Télécharge un fichier en flux vers `$target` sans jamais lire plus de
     * `$maxBytes + 1` octets. Retourne le nombre d'octets lus : au-delà de
     * `$maxBytes`, le fichier dépasse la limite et la lecture s'est arrêtée.
     *
     * @param  resource  $target  flux ouvert en écriture
     *
     * @throws TelegramApiException
     */
    public function downloadFile(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $filePath, int $maxBytes, $target): int
    {
        try {
            $response = Http::withOptions(['stream' => true])
                ->timeout(60)
                ->connectTimeout(5)
                ->get(self::BASE_URL.'/file/bot'.$token.'/'.$filePath);
        } catch (Throwable) {
            // Le message de toute exception de transport (Laravel ou Guzzle) contient
            // l'adresse, donc le token : aucune n'est conservée.
            throw new TelegramApiException('downloadFile', null, 'connection failed');
        }

        if (! $response->successful()) {
            throw new TelegramApiException('downloadFile', $response->status(), 'download failed');
        }

        $length = $response->header('Content-Length');

        if (is_numeric($length) && (int) $length > $maxBytes) {
            // Taille annoncée au-delà de la limite : rien n'est lu.
            return $maxBytes + 1;
        }

        $read = 0;
        // Le délai de Guzzle n'est qu'un délai d'inactivité entre deux lectures : sans
        // échéance, un flux lent ne finirait jamais.
        $deadline = now()->addSeconds(self::DOWNLOAD_DEADLINE_SECONDS);

        try {
            $body = $response->toPsrResponse()->getBody();

            while ($read <= $maxBytes && ! $body->eof()) {
                if (now()->greaterThan($deadline)) {
                    throw new TelegramApiException('downloadFile', null, 'timeout');
                }

                $chunk = $body->read(min(1_048_576, $maxBytes + 1 - $read));

                if ($chunk === '') {
                    break;
                }

                if (fwrite($target, $chunk) !== strlen($chunk)) {
                    // Disque plein : un fichier tronqué ne doit pas être rangé.
                    throw new TelegramApiException('downloadFile', null, 'write failed');
                }

                $read += strlen($chunk);
            }
        } catch (TelegramApiException $e) {
            throw $e;
        } catch (Throwable) {
            throw new TelegramApiException('downloadFile', null, 'connection failed');
        }

        return $read;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  int  $httpTimeout  secondes avant abandon de la requête HTTP
     * @param  array{field: string, contents: resource, filename: string}|null  $upload  fichier joint (corps multipart)
     * @return array<string, mixed>
     *
     * @throws TelegramApiException
     */
    private function call(#[\SensitiveParameter] string $token, string $method, #[\SensitiveParameter] array $params = [], int $httpTimeout = 10, #[\SensitiveParameter] ?array $upload = null): array
    {
        try {
            $request = Http::acceptJson()
                ->timeout($httpTimeout)
                ->connectTimeout(5);

            if ($upload !== null) {
                $request = $request->attach($upload['field'], $upload['contents'], $upload['filename']);
            }

            $response = $request->post(self::BASE_URL.'/bot'.$token.'/'.$method, $params);
        } catch (ConnectionException $e) {
            // Le message de l'exception contient l'adresse (donc le token) : il
            // ne sert qu'à classer l'erreur, jamais stocké ni journalisé.
            throw new TelegramApiException($method, null, 'connection failed', notSent: self::connectionNeverEstablished($e->getMessage()));
        } catch (StrayRequestException) {
            // Garde des tests (`Http::preventStrayRequests()`) : une erreur de programmation, pas
            // une panne réseau. Son message contient l'adresse, donc le token : il n'est pas repris.
            throw new LogicException('Stray Telegram request');
        } catch (Throwable) {
            // Tout autre échec de transport : son message peut contenir l'adresse, donc le
            // token ; l'issue est inconnue.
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
