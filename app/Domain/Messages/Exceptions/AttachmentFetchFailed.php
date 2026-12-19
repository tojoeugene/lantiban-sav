<?php

namespace App\Domain\Messages\Exceptions;

use App\Domain\Telegram\TelegramApiException;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * Échec du job de récupération d'un fichier reçu. Le message est sûr par
 * construction : description d'une `TelegramApiException` (méthode, code,
 * motif), motif fixe ou classe de l'erreur. Il ne contient ni adresse, ni
 * token, ni identifiant ou chemin de fichier Telegram, et l'exception d'origine
 * n'est jamais conservée comme précédente (INV-4). Il alimente
 * `attachments.error_message`.
 */
class AttachmentFetchFailed extends RuntimeException
{
    public static function fromTelegram(TelegramApiException $e): self
    {
        return new self($e->getMessage());
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function from(Throwable $e): self
    {
        $message = class_basename($e);

        if ($e instanceof QueryException) {
            $message .= ' SQLSTATE '.(string) $e->getCode();
        }

        return new self($message);
    }
}
