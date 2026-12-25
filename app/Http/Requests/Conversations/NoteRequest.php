<?php

namespace App\Http\Requests\Conversations;

use App\Http\Requests\Concerns\ValidatesMentions;
use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Note interne (F08). Le périmètre se résout d'abord (404), puis la politique
 * `addNote` (403), puis la saisie : une permission et le périmètre, jamais un
 * rôle (INV-1). Aucun autre champ n'est lu : direction et statut d'envoi ne
 * viennent jamais de la requête (INV-2).
 */
class NoteRequest extends FormRequest
{
    use ResolvesVisibleConversation, ValidatesMentions;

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
            'content' => ['required', 'string', 'max:4096', $this->readableText('Saisissez une note.')],
            // Une note ne porte jamais de fichier (Q48 §7, INV-2).
            'file' => ['prohibited'],
        ];
    }

    /**
     * Un fichier, quel que soit le champ qui le porte, refuse la note ; puis
     * les mentions (Q74).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->allFiles() !== [] && ! $validator->errors()->has('file')) {
                $validator->errors()->add('file', 'Une note ne peut pas porter de fichier.');
            }

            $this->checkMentions($validator, $this->conversation());
        }];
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
            'file.prohibited' => 'Une note ne peut pas porter de fichier.',
        ];
    }
}
