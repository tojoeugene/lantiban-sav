<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Saisie d'un ticket sans conversation (F09, Q51 §1, Q55 §1). La route est
 * protégée par `can:tickets.create` : 403 avant toute validation, sans numéro
 * consommé. Les middlewares `TrimStrings` et `ConvertEmptyStringsToNull`
 * retirent les espaces de début et de fin et rendent un champ vide nul. Le
 * responsable doit être un membre actif de l'équipe choisie (R16) : refusé ici,
 * avant la transaction, pour ne consommer aucun numéro.
 */
class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            // Borne basse : PostgreSQL refuse l'année 0000 (erreur 500 sinon).
            'due_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'assigned_user_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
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
            'title.max' => 'Le titre ne doit pas dépasser 200 caractères.',
            'description.string' => 'Saisissez une description valide.',
            'description.max' => 'La description ne doit pas dépasser 10 000 caractères.',
            'status.enum' => 'Choisissez un statut de la liste.',
            'priority.enum' => 'Choisissez une priorité de la liste.',
            'due_at.date_format' => 'Saisissez une date valide.',
            'due_at.after_or_equal' => 'Saisissez une date valide.',
            'team_id.required' => 'Choisissez une équipe.',
            'team_id.integer' => 'Choisissez une équipe.',
            'team_id.exists' => 'Choisissez une équipe.',
            'assigned_user_id.integer' => "Cet agent n'appartient pas à l'équipe choisie.",
            'customer_id.integer' => 'Choisissez un client de la liste.',
            'customer_id.exists' => 'Choisissez un client de la liste.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['team_id', 'assigned_user_id']) || $this->input('assigned_user_id') === null) {
                return;
            }

            $isMember = Team::query()->find($this->integer('team_id'))
                ?->activeMembers()
                ->whereKey($this->integer('assigned_user_id'))
                ->exists();

            if ($isMember !== true) {
                $validator->errors()->add('assigned_user_id', "Cet agent n'appartient pas à l'équipe choisie.");
            }
        }];
    }

    /**
     * Champs du ticket, avec le statut et la priorité par défaut (Q51 §1).
     *
     * @return array{title: string, description: string|null, status: TicketStatus, priority: TicketPriority, due_at: string|null}
     */
    public function fields(): array
    {
        $description = $this->input('description');
        $due = $this->input('due_at');

        return [
            'title' => $this->string('title')->toString(),
            'description' => is_string($description) && $description !== '' ? $description : null,
            'status' => $this->enum('status', TicketStatus::class) ?? TicketStatus::New,
            'priority' => $this->enum('priority', TicketPriority::class) ?? TicketPriority::Normal,
            'due_at' => is_string($due) && $due !== '' ? $due : null,
        ];
    }

    public function team(): Team
    {
        return Team::query()->findOrFail($this->integer('team_id'));
    }

    public function assignee(): ?User
    {
        return $this->input('assigned_user_id') === null
            ? null
            : User::query()->findOrFail($this->integer('assigned_user_id'));
    }

    public function customer(): ?Customer
    {
        return $this->input('customer_id') === null
            ? null
            : Customer::query()->findOrFail($this->integer('customer_id'));
    }
}
