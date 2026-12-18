<?php

namespace App\Domain\Telegram\Actions\Concerns;

use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Vérification d'un token auprès de Telegram (`getMe`), refus de métier sous le
 * champ `token` (E02-REQ-02, E02-REQ-03). À appeler hors de toute transaction.
 */
trait VerifiesBotToken
{
    /**
     * @return array{id: int, username?: string}
     *
     * @throws ValidationException
     */
    protected function identify(TelegramClient $client, #[\SensitiveParameter] string $token): array
    {
        try {
            return $client->getMe($token);
        } catch (TelegramApiException $e) {
            if ($e->isTokenRejected()) {
                throw ValidationException::withMessages(['token' => 'Token refusé par Telegram']);
            }

            Log::warning('Telegram call failed', $e->logContext());

            throw ValidationException::withMessages(['token' => 'Telegram n\'a pas pu être joint. Réessayez.']);
        }
    }
}
