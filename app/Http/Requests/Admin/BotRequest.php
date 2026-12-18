<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Règles communes des formulaires de bot. L'accès est déjà contrôlé par
 * `can:bots.manage` sur la route.
 */
abstract class BotRequest extends FormRequest
{
    protected const TOKEN_FORMAT = '/^\d+:[A-Za-z0-9_-]+$/';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function nameRules(): array
    {
        return ['name' => ['required', 'string', 'max:255']];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function tokenRules(): array
    {
        return ['token' => ['required', 'string', 'max:255', 'regex:'.self::TOKEN_FORMAT]];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function teamRules(): array
    {
        return ['default_team_id' => ['required', 'integer', 'exists:teams,id']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom d\'affichage est obligatoire.',
            'token.required' => 'Le token est obligatoire.',
            'token.regex' => 'Format de token invalide.',
            'default_team_id.required' => 'L\'équipe par défaut est obligatoire.',
            'default_team_id.integer' => 'L\'équipe par défaut est obligatoire.',
            'default_team_id.exists' => 'L\'équipe par défaut est obligatoire.',
        ];
    }
}
