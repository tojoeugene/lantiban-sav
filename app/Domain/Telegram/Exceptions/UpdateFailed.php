<?php

namespace App\Domain\Telegram\Exceptions;

use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * Échec d'enregistrement ou de traitement d'un update. Le message ne porte que
 * la classe de l'erreur et un code : les liaisons SQL et les traces d'une
 * exception d'origine contiennent le contenu brut, donc elle n'est jamais
 * conservée comme exception précédente (INV-4).
 */
class UpdateFailed extends RuntimeException
{
    public static function from(Throwable $e): self
    {
        $message = class_basename($e);

        if ($e instanceof QueryException) {
            $message .= ' SQLSTATE '.(string) $e->getCode();
        } elseif ($e instanceof MalformedUpdate) {
            $message .= ': '.$e->getMessage();
        }

        return new self($message);
    }
}
