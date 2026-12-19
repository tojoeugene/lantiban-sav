<?php

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lien d'une identité à une fiche (F12, Q50 §3). La route est protégée par
 * `can:customers.manage` (403 avant toute validation).
 */
class CustomerIdentityRequest extends FormRequest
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
            'participant_id' => ['required', 'integer', 'exists:telegram_participants,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'participant_id.required' => 'Identité introuvable.',
            'participant_id.integer' => 'Identité introuvable.',
            'participant_id.exists' => 'Identité introuvable.',
        ];
    }

    public function participantId(): int
    {
        return $this->integer('participant_id');
    }
}
