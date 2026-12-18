<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateUser
{
    /**
     * Crée un compte actif. Le mot de passe initial est aléatoire et inconnu
     * de tous (INV-4) : l'administrateur en génère un avec GeneratePassword.
     *
     * @param  list<int>  $teamIds
     */
    public function handle(string $name, string $email, RoleName $role, array $teamIds, ?string $password = null): User
    {
        return DB::transaction(function () use ($name, $email, $role, $teamIds, $password): User {
            $user = User::query()->create([
                'name' => $name,
                'email' => Str::lower($email),
                'password' => $password ?? Str::password(32),
                'role_id' => Role::idFor($role),
                'is_active' => true,
            ]);

            $user->teams()->sync($teamIds);

            return $user;
        });
    }
}
