<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée un compte administrateur actif (E01-REQ-04). Les données sont déjà
 * validées par l'appelant ; le mot de passe est haché par le modèle.
 */
class CreateAdministrator
{
    public function handle(string $name, string $email, string $password): User
    {
        return DB::transaction(fn (): User => User::query()->create([
            'name' => $name,
            'email' => Str::lower($email),
            'password' => $password,
            'role_id' => Role::idFor(RoleName::Admin),
            'is_active' => true,
        ]));
    }
}
