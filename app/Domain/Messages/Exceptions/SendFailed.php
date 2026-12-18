<?php

namespace App\Domain\Messages\Exceptions;

use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * Échec du job d'envoi des réponses. Le message ne porte que la classe de
 * l'erreur et un code : les liaisons SQL et les traces d'une exception
 * d'origine contiennent le texte de la réponse, donc elle n'est jamais
 * conservée comme exception précédente (INV-4).
 */
class SendFailed extends RuntimeException
{
    public static function from(Throwable $e): self
    {
        $message = class_basename($e);

        if ($e instanceof QueryException) {
            $message .= ' SQLSTATE '.(string) $e->getCode();
        }

        return new self($message);
    }
}
