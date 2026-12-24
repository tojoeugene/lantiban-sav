<?php

namespace App\Domain\Messages\Contracts;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use Illuminate\Database\Query\Builder;

/**
 * Accès à un message par un ticket (R17, Q60) : sert à la seule portée
 * `Message::visibleTo`. Déclaré ici et mis en œuvre par le module des tickets,
 * dont les messages ne dépendent pas.
 */
interface LinkedMessageAccess
{
    /** Sous-requête des `message_id` liés à un ticket visible. */
    public function messageIds(User $user, Perimeter $perimeter): Builder;
}
