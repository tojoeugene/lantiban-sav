<?php

namespace App\Domain\Identity\Actions\Concerns;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RolePermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Règle Q33 : l'application garde toujours au moins un administrateur actif,
 * et un administrateur ne coupe pas lui-même son accès. « Administrateur »
 * veut dire : détient la permission `users.manage` (INV-1, pas de nom de rôle).
 */
trait GuardsLastAdministrator
{
    /**
     * Verrouille tous les administrateurs actifs (ordre des identifiants, pour
     * éviter les verrous croisés) puis le compte modifié, et renvoie ce
     * dernier à jour. À appeler dans la transaction de l'action.
     */
    private function lockForAdminGuard(User $user): User
    {
        $this->activeAdministrators()->orderBy('id')->lockForUpdate()->get(['id']);

        return User::query()->whereKey($user->getKey())->lockForUpdate()->with('role')->firstOrFail();
    }

    /**
     * @return Builder<User>
     */
    private function activeAdministrators(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('role_id', $this->administratorRoleIds());
    }

    /**
     * @return list<int>
     */
    private function administratorRoleIds(): array
    {
        return array_values(array_map(
            fn (RoleName $role): int => Role::idFor($role),
            array_filter(
                RoleName::cases(),
                fn (RoleName $role): bool => RolePermissions::allows($role, Permission::UsersManage),
            ),
        ));
    }

    private function isActiveAdministrator(User $user): bool
    {
        return $user->is_active && $user->hasPermission(Permission::UsersManage);
    }

    /**
     * @throws ValidationException
     */
    private function refuseIfLastAdministrator(User $user, string $field): void
    {
        if ($this->isActiveAdministrator($user) && $this->activeAdministrators()->count() <= 1) {
            throw ValidationException::withMessages([
                $field => 'Impossible : l\'application doit garder au moins un administrateur actif.',
            ]);
        }
    }
}
