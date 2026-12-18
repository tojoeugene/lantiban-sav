<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Actions\Concerns\GuardsLastAdministrator;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RolePermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    use GuardsLastAdministrator;

    /**
     * @param  list<int>  $teamIds
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user, string $name, string $email, RoleName $role, array $teamIds): User
    {
        return DB::transaction(function () use ($actor, $user, $name, $email, $role, $teamIds): User {
            $user = $this->lockForAdminGuard($user);

            if ($user->hasPermission(Permission::UsersManage) && ! RolePermissions::allows($role, Permission::UsersManage)) {
                if ($actor->is($user)) {
                    throw ValidationException::withMessages([
                        'role' => 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur.',
                    ]);
                }

                $this->refuseIfLastAdministrator($user, 'role');
            }

            $user->forceFill([
                'name' => $name,
                'email' => Str::lower($email),
                'role_id' => Role::idFor($role),
            ])->save();

            $user->teams()->sync($teamIds);

            return $user;
        });
    }
}
