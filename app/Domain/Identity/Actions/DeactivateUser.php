<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Actions\Concerns\GuardsLastAdministrator;
use App\Domain\Identity\Events\UserDeactivated;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateUser
{
    use GuardsLastAdministrator;

    /**
     * Désactive le compte et supprime ses sessions ouvertes (R30, E01-REQ-19).
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): User
    {
        return DB::transaction(function () use ($actor, $user): User {
            $user = $this->lockForAdminGuard($user);

            if ($actor->is($user)) {
                throw ValidationException::withMessages([
                    'user' => 'Vous ne pouvez pas désactiver votre propre compte.',
                ]);
            }

            $this->refuseIfLastAdministrator($user, 'user');

            $user->forceFill(['is_active' => false])->save();

            DB::table(config('session.table'))->where('user_id', $user->getKey())->delete();

            // Après validation : le temps réel coupe l'onglet ouvert (Q49 §7).
            UserDeactivated::dispatch($user->getKey());

            return $user;
        });
    }
}
