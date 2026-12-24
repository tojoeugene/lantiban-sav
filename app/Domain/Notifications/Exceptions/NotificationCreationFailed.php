<?php

namespace App\Domain\Notifications\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Échec du job d'une notification, sûr par construction (Q72 §4, INV-4) : la
 * classe de l'erreur seulement, et l'exception d'origine n'est jamais conservée
 * comme précédente. C'est elle qu'enregistrent le journal et `failed_jobs`.
 */
class NotificationCreationFailed extends RuntimeException
{
    public static function from(Throwable $e): self
    {
        return new self(class_basename($e));
    }
}
