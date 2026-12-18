<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Réponse à une conversation (F07). La conversation se résout dans le
 * périmètre de l'utilisateur (404 hors périmètre), puis la politique `reply`
 * est contrôlée (403) : une permission et le périmètre, jamais un rôle (INV-1).
 */
class ReplyRequest extends FormRequest
{
    private ?Conversation $resolved = null;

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
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Le middleware TrimStrings transforme une saisie blanche en null.
            'content' => ['required', 'string', 'max:4096'],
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
            'content.required' => 'Saisissez une réponse.',
            'content.string' => 'Saisissez une réponse.',
            'content.max' => 'La réponse ne doit pas dépasser 4 096 caractères.',
            'reply_to.integer' => 'Ce message ne peut pas être cité.',
            'reply_to.exists' => 'Ce message ne peut pas être cité.',
        ];
    }
}
