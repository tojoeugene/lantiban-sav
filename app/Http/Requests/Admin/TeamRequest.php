<?php

namespace App\Http\Requests\Admin;

use App\Domain\Teams\Models\Team;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class TeamRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', $this->nameIsFree(...)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de l\'équipe est obligatoire.',
        ];
    }

    public function description(): ?string
    {
        $description = trim((string) $this->input('description'));

        return $description === '' ? null : $description;
    }

    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $current = $this->route('team');

        $query = Team::query()->whereRaw('lower(name) = ?', [Str::lower(trim((string) $value))]);

        if ($current instanceof Team) {
            $query->whereKeyNot($current->getKey());
        }

        $taken = $query->exists();

        if ($taken) {
            $fail('Une équipe porte déjà ce nom.');
        }
    }
}
