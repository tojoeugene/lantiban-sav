<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Identity\Models\User;
use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Affectation d'une conversation (F11, Q61). Permission de réaffecter (403),
 * périmètre (404), politique `assign` (403), puis la saisie (422). Aucun
 * middleware de route ne sait dire « l'une des deux permissions ». L'agent
 * est contrôlé par le service seul, sous verrou.
 */
class AssignConversationRequest extends FormRequest
{
    use ResolvesVisibleConversation;

    public function authorize(): bool
    {
        $user = $this->user();
        abort_unless($user instanceof User && app(AssignmentRights::class)->canReassignSomewhere($user), 403);

        return Gate::forUser($user)->allows('assign', $this->conversation());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'team_id' => ['bail', 'required', 'integer', 'exists:teams,id'],
            'assigned_user_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'team_id.required' => 'Choisissez une équipe.',
            'team_id.integer' => 'Choisissez une équipe.',
            'team_id.exists' => 'Choisissez une équipe.',
            'assigned_user_id.integer' => "Cet agent n'appartient pas à l'équipe choisie.",
        ];
    }
}
