<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Identity\Models\User;
use App\Http\Requests\Tickets\Concerns\ResolvesVisibleTicket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Affectation d'un ticket (F11, Q61, Q71). Permission de réaffecter (403),
 * périmètre (404), politique `assign` (403), puis la saisie (422). Aucun
 * middleware de route ne sait dire « l'une des deux permissions ». Le
 * responsable est contrôlé par le service seul, sous verrou.
 */
class AssignTicketRequest extends FormRequest
{
    use ResolvesVisibleTicket;

    public function authorize(): bool
    {
        $user = $this->user();
        abort_unless($user instanceof User && app(AssignmentRights::class)->canReassignSomewhere($user), 403);

        return Gate::forUser($user)->allows('assign', $this->ticket());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'team_id' => ['bail', 'required', 'integer', 'exists:teams,id'],
            'assigned_user_id' => ['nullable', 'integer'],
            // Affectation depuis la charge : seulement un ticket sans responsable (Q79 §2).
            'only_if_free' => ['sometimes', 'boolean'],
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
