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
        public readonly ?int $retryAfter = null,
        public readonly bool $notSent = false,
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
     * Limitation de débit (429) : `retryAfter` donne l'attente en secondes.
     */
    public function isRateLimited(): bool
    {
        return $this->errorCode === 429;
    }

    /**
     * Erreur temporaire : Telegram n'a rien accepté (erreur 5xx, ou connexion
     * impossible à établir). L'envoi peut être retenté (Q45 §1).
     */
    public function isTemporary(): bool
    {
        return ($this->errorCode !== null && $this->errorCode >= 500)
            || ($this->errorCode === null && $this->notSent);
    }

    /**
     * Aucune réponse exploitable alors que la requête a pu partir (délai de
     * réponse dépassé, connexion coupée, réponse illisible, ou réponse 2xx/3xx
     * sans `ok`) : l'issue est inconnue, il ne faut pas renvoyer (R10, Q45 §2).
     */
    public function isUncertain(): bool
    {
        return ($this->errorCode === null && ! $this->notSent)
            || ($this->errorCode !== null && $this->errorCode < 400);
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
