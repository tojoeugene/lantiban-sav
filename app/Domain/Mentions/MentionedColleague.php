<?php

namespace App\Domain\Mentions;

/**
 * Mention demandée par le navigateur : un compte et la place de son nom dans le
 * texte, en unités UTF-16. Jamais le nom : le serveur le lit lui-même.
 */
final readonly class MentionedColleague
{
    public function __construct(
        public int $userId,
        public int $offset,
        public int $length,
    ) {}
}
