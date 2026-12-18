<?php

namespace App\Http\Requests\Admin;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Champs communs de création et de modification d'un compte. L'accès est déjà
 * contrôlé par `can:users.manage` sur la route.
 */
abstract class UserRequest extends FormRequest
{
    /**
     * Compte exclu du contrôle d'unicité (modification).
     */
    abstract protected function editedUser(): ?User;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->emailIsFree(...)],
            'role' => ['required', Rule::enum(RoleName::class)],
            'team_ids' => ['array'],
            'team_ids.*' => ['integer', Rule::exists('teams', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom est obligatoire.',
            'email.required' => 'L\'adresse e-mail est obligatoire.',
            'email.email' => 'Saisissez une adresse e-mail valide.',
            'role.required' => 'Le rôle est obligatoire.',
        ];
    }

    public function roleName(): RoleName
    {
        return RoleName::from($this->string('role')->toString());
    }

    /**
     * @return list<int>
     */
    public function teamIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('team_ids', []))));
    }

    /**
     * Unicité insensible à la casse, comparée à l'e-mail enregistré en minuscules.
     */
    private function emailIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower((string) $value)])
            ->when($this->editedUser(), fn ($query, User $user) => $query->whereKeyNot($user->getKey()))
            ->exists();

        if ($taken) {
            $fail('Cette adresse e-mail est déjà utilisée.');
        }
    }
}
