<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\OutgoingFile;
use App\Http\Requests\Concerns\ValidatesMentions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Réponse à une conversation (F07). La conversation se résout dans le
 * périmètre de l'utilisateur (404 hors périmètre), puis la politique `reply`
 * est contrôlée (403) : une permission et le périmètre, jamais un rôle (INV-1).
 * `authorize()` passe avant la validation : un envoi non autorisé n'est jamais
 * inspecté ni rangé. Un seul fichier, vérifié en taille puis en type lu dans
 * son contenu, avant tout enregistrement (Q48). Les mentions de participants
 * sont vérifiées après les droits (Q75 §4).
 */
class ReplyRequest extends FormRequest
{
    use ValidatesMentions;

    private ?Conversation $resolved = null;

    private ?OutgoingFile $outgoing = null;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('reply', $this->conversation());
    }

    public function conversation(): Conversation
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $this->resolved ??= Conversation::query()
            ->visibleTo($user)
            ->findOrFail((string) $this->route('conversation'));
    }

    /**
     * `FormData` envoie les retours à la ligne en `\r\n`, ce qui décalerait les
     * positions comptées par le navigateur. Sans mention, rien ne change.
     */
    protected function prepareForValidation(): void
    {
        $content = $this->input('content');

        if (is_string($content) && ! in_array($this->input('mentions'), [null, []], true)) {
            $this->merge(['content' => str_replace("\r\n", "\n", $content)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Le middleware TrimStrings transforme une saisie blanche en null. Avec un
            // fichier, le texte est sa légende (Q48 §4).
            'content' => ['nullable', 'string', 'required_without:file', 'max:'.($this->hasFile('file') ? OutgoingFile::CAPTION_MAX : 4096)],
            'file' => ['bail', 'nullable', 'file', 'max:'.(Attachment::maxSizeMb() * 1024)],
            // Citer un message qui porte un identifiant Telegram, de cette conversation (Q41 §4).
            'reply_to' => [
                'nullable',
                'integer',
                Rule::exists('messages', 'id')
                    ->where('conversation_id', $this->conversation()->id)
                    ->whereNotNull('telegram_message_id'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required_without' => 'Saisissez une réponse.',
            'content.string' => 'Saisissez une réponse.',
            'content.max' => $this->hasFile('file')
                ? 'La légende ne doit pas dépasser 1 024 caractères.'
                : 'La réponse ne doit pas dépasser 4 096 caractères.',
            'file.file' => 'Joignez un seul fichier.',
            'file.max' => 'Le fichier dépasse '.Attachment::maxSizeMb().' Mo.',
            'file.uploaded' => "Le fichier n'a pas pu être reçu. Réessayez.",
            'reply_to.integer' => 'Ce message ne peut pas être cité.',
            'reply_to.exists' => 'Ce message ne peut pas être cité.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkParticipantMentions($validator, $this->conversation()->chat), function (Validator $validator): void {
            if (count(Arr::flatten($this->allFiles())) > 1) {
                $validator->errors()->add('file', 'Joignez un seul fichier.');

                return;
            }

            $file = $this->file('file');

            // La taille est déjà vérifiée par les règles : le contenu n'est lu qu'ensuite.
            if (! $file instanceof UploadedFile || ! $file->isValid() || $validator->errors()->has('file')) {
                return;
            }

            $this->outgoing = OutgoingFile::inspect($file);

            if ($this->outgoing === null) {
                $validator->errors()->add('file', "Ce type de fichier n'est pas accepté.");
            }
        }];
    }

    /**
     * Le fichier de la réponse, vérifié ; nul sans fichier.
     */
    public function outgoingFile(): ?OutgoingFile
    {
        return $this->outgoing;
    }
}
