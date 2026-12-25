<?php

namespace App\Domain\Mentions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Des collègues sont mentionnés dans une note (`conversationId`) ou dans un
 * commentaire (`ticketId`) (AD-4, Q74). Identifiants seulement, jamais un texte
 * ni un nom (INV-4). Il ne sert qu'aux notifications : il n'est pas diffusé.
 */
class ColleaguesMentioned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<int>  $userIds  sans répétition
     */
    public function __construct(
        public readonly ?int $conversationId,
        public readonly ?int $ticketId,
        public readonly int $byUserId,
        public readonly array $userIds,
    ) {}
}
