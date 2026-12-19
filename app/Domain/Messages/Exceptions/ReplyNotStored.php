<?php

namespace App\Domain\Messages\Exceptions;

use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * La réponse n'a pas pu être enregistrée. Le message ne porte que la classe de
 * l'erreur et son code SQLSTATE : les liaisons SQL d'une `QueryException`
 * contiennent le texte de la réponse et le nom du fichier, donc elle n'est
 * jamais conservée comme exception précédente (INV-4).
 */
class ReplyNotStored extends RuntimeException
{
    public static function from(QueryException $e): self
    {
        return new self('QueryException SQLSTATE '.(string) $e->getCode());
    }
}
