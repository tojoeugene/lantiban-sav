<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Changement de priorité (F06, R25). Périmètre (404), politique `update`
 * (403), puis valeur de `ConversationPriority` (422).
 */
class ConversationPriorityRequest extends FormRequest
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
            'priority' => ['required', Rule::enum(ConversationPriority::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'priority.required' => 'Priorité inconnue.',
            'priority.enum' => 'Priorité inconnue.',
        ];
    }
}
