<?php

namespace App\Http\Requests\Admin;

use App\Domain\CannedResponses\Models\CannedResponse;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Titre et texte d'une réponse prédéfinie (F16, Q67). La route exige
 * `canned_responses.manage` (403) ; la réponse modifiée se résout ensuite (404),
 * avant la saisie. Le middleware `TrimStrings` retire les espaces de début et de
 * fin. Deux réponses peuvent porter le même titre (Q77).
 */
class CannedResponseRequest extends FormRequest
{
    private ?CannedResponse $resolved = null;

    public function authorize(): bool
    {
        $this->currentResponse();

        return true;
    }

    /**
     * Réponse prédéfinie de l'adresse ; nulle à la création.
     */
    public function currentResponse(): ?CannedResponse
    {
        $id = $this->route('cannedResponse');

        return $id === null ? null : $this->resolved ??= CannedResponse::query()->findOrFail((string) $id);
    }

    /**
     * Un retour à la ligne compte pour un caractère, et le texte s'enregistre tel
     * que le champ de réponse le recevra.
     */
    protected function prepareForValidation(): void
    {
        $content = $this->input('content');

        if (is_string($content)) {
            $this->merge(['content' => str_replace("\r\n", "\n", $content)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // La règle `regex` refuse aussi l'octet nul et l'UTF-8 invalide, que PostgreSQL rejetterait (500).
        return [
            'title' => ['bail', 'required', 'string', 'max:100', 'regex:/^[^\x00]*$/Du'],
            'content' => ['bail', 'required', 'string', 'max:4096', 'regex:/^[^\x00]*$/Du'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Saisissez un titre.',
            'title.string' => 'Saisissez un titre.',
            'title.regex' => 'Saisissez un titre.',
            'title.max' => 'Le titre ne doit pas dépasser 100 caractères.',
            'content.required' => 'Saisissez un texte.',
            'content.string' => 'Saisissez un texte.',
            'content.regex' => 'Saisissez un texte.',
            'content.max' => 'Le texte ne doit pas dépasser 4 096 caractères.',
        ];
    }
}
