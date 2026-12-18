<?php

namespace App\Domain\Telegram;

use RuntimeException;

/**
 * Échec d'un appel à la Bot API. Le message ne contient ni l'adresse de l'API
 * (elle porte le token) ni le token, et l'exception n'a jamais de précédente
 * (AD-6, INV-4).
 */
class TelegramApiException extends RuntimeException
{
    public function __construct(
        public readonly string $method,
        public readonly ?int $errorCode,
        public readonly string $description,
    ) {
        parent::__construct("Telegram {$method} failed".($errorCode === null ? '' : " ({$errorCode})").": {$description}");
    }

    /**
     * Telegram refuse le token : 401, ou 404 quand le token est mal formé.
     */
    public function isTokenRejected(): bool
    {
        return in_array($this->errorCode, [401, 404], true);
    }

    /**
     * Contexte de journal sûr : méthode et code seulement.
     *
     * @return array{method: string, code: int|null}
     */
    public function logContext(): array
    {
        return ['method' => $this->method, 'code' => $this->errorCode];
    }
}
