<?php

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paramètres d'URL de la liste des clients : `?nom=` (Q54 §2). Aucune erreur de
 * validation : une valeur invalide compte comme absente. La route est
 * protégée par `can:customers.view`.
 */
class CustomerListRequest extends FormRequest
{
    public const KEY_NAME = 'nom';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }

    public function name(): ?string
    {
        $value = $this->query(self::KEY_NAME);
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
