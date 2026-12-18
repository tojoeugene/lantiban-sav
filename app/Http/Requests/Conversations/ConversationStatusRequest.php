<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Fermeture ou réouverture (F06, R25). Périmètre (404), politique `update`
 * (403), puis valeur de `ConversationStatus` (422).
 */
class ConversationStatusRequest extends FormRequest
{
    use ResolvesVisibleConversation;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('update', $this->conversation());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ConversationStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Statut inconnu.',
            'status.enum' => 'Statut inconnu.',
        ];
    }
}
