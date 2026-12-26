<?php

namespace App\Console;

use RuntimeException;

/**
 * Un outil externe (`restic`, `pg_dump`, `pg_restore`) n'a pas réussi (Q81).
 * La sortie de l'outil sert seulement à la commande : elle n'est jamais
 * affichée ni journalisée (INV-4).
 */
class ToolFailed extends RuntimeException
{
    public function __construct(
        public readonly string $step,
        public readonly ?int $exitCode,
        public readonly bool $wrongKey = false,
        public readonly string $output = '',
        public readonly string $errorOutput = '',
    ) {
        parent::__construct("Étape « {$step} » en échec.");
    }

    /**
     * La cause, sans la sortie de l'outil. Sans code : le délai est dépassé.
     */
    public function cause(): string
    {
        return $this->exitCode === null ? 'délai dépassé' : "code {$this->exitCode}";
    }
}
