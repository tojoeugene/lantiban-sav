<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Tickets\Enums\TicketPriority;
use App\Http\Requests\Tickets\Concerns\ResolvesVisibleTicket;
use App\Http\Requests\Tickets\Concerns\ValidatesTicketFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Modification d'un ticket (F09, Q52, Q57 §1). La route exige
 * `tickets.update` (403 avant tout) ; le périmètre se résout d'abord (404),
 * puis la politique `update` (403), puis la saisie : mêmes limites et mêmes
 * erreurs qu'à la création (Q51 §1, Q55 §1). Le formulaire entier est reçu :
 * un champ vidé est enregistré vide. Ni le statut, ni l'équipe, ni le
 * responsable ne se changent ici.
 */
class UpdateTicketRequest extends FormRequest
{
    use ResolvesVisibleTicket;
    use ValidatesTicketFields;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('update', $this->ticket());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = $this->ticketFieldRules();

        // Le formulaire entier est renvoyé : un champ absent est refusé, un champ vidé est enregistré vide.
        return [
            ...$rules,
            'description' => ['present', ...$rules['description']],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'due_at' => ['present', ...$rules['due_at']],
            'customer_id' => ['present', ...$rules['customer_id']],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->ticketFieldMessages(),
            'priority.required' => 'Choisissez une priorité de la liste.',
            'description.present' => 'Saisissez une description valide.',
            'due_at.present' => 'Saisissez une date valide.',
            'customer_id.present' => 'Choisissez un client de la liste.',
        ];
    }

    /**
     * Les cinq champs modifiables, normalisés comme `UpdateTicket` les compare.
     *
     * @return array{title: string, description: string|null, priority: TicketPriority, due_at: string|null, customer_id: int|null}
     */
    public function fields(): array
    {
        $description = $this->input('description');
        $due = $this->input('due_at');

        return [
            'title' => $this->string('title')->toString(),
            'description' => is_string($description) && $description !== '' ? $description : null,
            'priority' => $this->enum('priority', TicketPriority::class) ?? TicketPriority::Normal,
            'due_at' => is_string($due) && $due !== '' ? $due : null,
            'customer_id' => $this->input('customer_id') === null ? null : $this->integer('customer_id'),
        ];
    }
}
