<?php

namespace App\Broadcasting;

use App\Domain\Identity\Models\User;

/**
 * Canal personnel `user.{id}` : l'utilisateur actif seul (Q49 §1). L'identifiant
 * arrive en texte : un identifiant non numérique est refusé (403), jamais une erreur.
 */
class UserChannel
{
    public function join(User $user, string $id): bool
    {
        return $user->is_active && ctype_digit($id) && $user->id === (int) $id;
    }
}
