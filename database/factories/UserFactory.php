<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Aucun mot de passe connu par défaut (INV-4) : un test qui se connecte
 * fixe lui-même le mot de passe.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => Str::password(32),
            'role_id' => fn (): int => Role::idFor(RoleName::Agent),
            'is_active' => true,
        ];
    }

    public function admin(): static
    {
        return $this->withRole(RoleName::Admin);
    }

    public function withRole(RoleName $role): static
    {
        return $this->state(fn (): array => [
            'role_id' => Role::idFor($role),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
