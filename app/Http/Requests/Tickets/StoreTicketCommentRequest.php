<?php

namespace App\Http\Requests\Tickets;

use App\Http\Requests\Tickets\Concerns\ResolvesVisibleTicket;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Commentaire interne d'un ticket (F09, R32, Q58). La route exige
 * `tickets.view` puis `tickets.comment` (403 avant tout) ; le périmètre se
 * résout d'abord (404), puis la politique `comment` (403), puis la saisie.
 * Seul `body` est lu : le ticket vient de l'adresse, l'auteur de la session
 * (INV-1, INV-2).
 */
class StoreTicketCommentRequest extends FormRequest
{
    use ResolvesVisibleTicket;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('comment', $this->ticket());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Le middleware TrimStrings transforme une saisie blanche en null.
            'body' => [
                'required',
                'string',
                'max:4096',
                // PostgreSQL refuse l'octet nul et l'UTF-8 invalide : une erreur de saisie, pas un 500.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8'))) {
                        $fail('Saisissez un commentaire.');
                    }
                },
            ],
            // Un commentaire ne porte jamais de fichier (Q58 §4).
            'file' => ['prohibited'],
        ];
    }

    /**
     * Un fichier, quel que soit le champ qui le porte, refuse le commentaire.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->allFiles() !== [] && ! $validator->errors()->has('file')) {
                $validator->errors()->add('file', 'Un commentaire ne peut pas porter de fichier.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Saisissez un commentaire.',
            'body.string' => 'Saisissez un commentaire.',
            'body.max' => 'Le commentaire ne doit pas dépasser 4 096 caractères.',
            'file.prohibited' => 'Un commentaire ne peut pas porter de fichier.',
        ];
    }

    public function body(): string
    {
        return $this->string('body')->value();
    }
}
