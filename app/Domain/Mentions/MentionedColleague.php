<?php

namespace App\Domain\Mentions;

/**
 * Mention demandée par le navigateur : un compte (note, commentaire) ou un
 * participant Telegram (réponse), et la place de son texte, en unités UTF-16.
 * Jamais le texte attendu : le serveur le lit lui-même.
 */
final readonly class MentionedColleague
{
    public function __construct(
        public int $id,
        public int $offset,
        public int $length,
    ) {}
}
