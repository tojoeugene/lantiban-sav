<?php

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Saisie d'une fiche client (F12, Q50 §1, Q54 §2). La route est protégée par
 * `can:customers.manage` (403 avant toute validation). Les espaces de début et
 * de fin sont retirés et un champ facultatif vide devient nul par les
 * middlewares `TrimStrings` et `ConvertEmptyStringsToNull`.
 * `participant_id` : l'identité à lier aussitôt à la fiche créée (Q54 §3).
 */
class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:4096'],
            'participant_id' => ['nullable', 'integer', 'exists:telegram_participants,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Saisissez le nom du client.',
            'name.string' => 'Saisissez le nom du client.',
            'name.max' => 'Ce champ ne doit pas dépasser 255 caractères.',
            'email.email' => 'Adresse e-mail invalide.',
            'email.string' => 'Adresse e-mail invalide.',
            'email.max' => 'Ce champ ne doit pas dépasser 255 caractères.',
            'phone.max' => 'Ce champ ne doit pas dépasser 50 caractères.',
            'notes.max' => 'Ce champ ne doit pas dépasser 4 096 caractères.',
            'participant_id.exists' => 'Identité introuvable.',
        ];
    }

    /**
     * Champs de la fiche, sans `participant_id`.
     *
     * @return array{name: string, email: string|null, phone: string|null, notes: string|null}
     */
    public function fields(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'email' => $this->nullableString('email'),
            'phone' => $this->nullableString('phone'),
            'notes' => $this->nullableString('notes'),
        ];
    }

    private function nullableString(string $key): ?string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? null : $value;
    }
}
