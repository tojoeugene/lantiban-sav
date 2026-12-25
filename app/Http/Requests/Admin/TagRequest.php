<?php

namespace App\Http\Requests\Admin;

use App\Domain\Tags\Actions\SaveTag;
use App\Domain\Tags\Models\Tag;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nom d'un tag (F13, Q66). La route exige `tags.manage` (403) ; le tag renommé
 * se résout ensuite (404), avant la saisie. Le middleware `TrimStrings` retire
 * les espaces de début et de fin.
 */
class TagRequest extends FormRequest
{
    private ?Tag $resolved = null;

    public function authorize(): bool
    {
        $this->currentTag();

        return true;
    }

    /**
     * Tag de l'adresse ; nul à la création.
     */
    public function currentTag(): ?Tag
    {
        $id = $this->route('tag');

        return $id === null ? null : $this->resolved ??= Tag::query()->findOrFail((string) $id);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // La règle `regex` refuse aussi l'octet nul et l'UTF-8 invalide, que PostgreSQL rejetterait (500).
        return ['name' => ['bail', 'required', 'string', 'max:50', 'regex:/^[^\x00]*$/Du', $this->nameIsFree(...)]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Saisissez un nom.',
            'name.string' => 'Saisissez un nom.',
            'name.regex' => 'Saisissez un nom.',
            'name.max' => 'Le nom ne doit pas dépasser 50 caractères.',
        ];
    }

    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        // Les deux côtés sont mis en minuscules par PostgreSQL, comme l'index unique.
        $query = Tag::query()->whereRaw('lower(name) = lower(?)', [$value]);
        $current = $this->currentTag();

        if ($current !== null) {
            $query->whereKeyNot($current->id);
        }

        if ($query->exists()) {
            $fail(SaveTag::TAKEN);
        }
    }
}
