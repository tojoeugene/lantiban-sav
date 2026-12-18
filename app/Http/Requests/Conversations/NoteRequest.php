<?php

namespace App\Http\Requests\Conversations;

use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Note interne (F08). Le périmètre se résout d'abord (404), puis la politique
 * `addNote` (403), puis la saisie : une permission et le périmètre, jamais un
 * rôle (INV-1). Aucun autre champ n'est lu : direction et statut d'envoi ne
 * viennent jamais de la requête (INV-2).
 */
class NoteRequest extends FormRequest
{
    use ResolvesVisibleConversation;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('addNote', $this->conversation());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Le middleware TrimStrings transforme une saisie blanche en null.
            'content' => ['required', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required' => 'Saisissez une note.',
            'content.string' => 'Saisissez une note.',
            'content.max' => 'La note ne doit pas dépasser 4 096 caractères.',
        ];
    }
}
