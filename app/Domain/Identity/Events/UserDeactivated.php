<?php

namespace App\Domain\Identity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Compte désactivé (R30, AD-4). Publié après la validation de la transaction,
 * avec l'identifiant seul ; le temps réel coupe la session ouverte (Q49 §7).
 */
class UserDeactivated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $userId) {}
}
