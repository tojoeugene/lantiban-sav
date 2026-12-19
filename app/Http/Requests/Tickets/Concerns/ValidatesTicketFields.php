<?php

namespace App\Http\Requests\Tickets\Concerns;

use App\Domain\Tickets\Enums\TicketPriority;
use Illuminate\Validation\Rule;

/**
 * Champs d'un ticket communs à la création et à la modification (Q51 §1,
 * Q55 §1, Q57 §1) : mêmes limites, mêmes messages.
 */
trait ValidatesTicketFields
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function ticketFieldRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            // Borne basse : PostgreSQL refuse l'année 0000 (erreur 500 sinon).
            'due_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function ticketFieldMessages(): array
    {
        return [
            'title.required' => 'Saisissez un titre.',
            'title.string' => 'Saisissez un titre.',
            'title.max' => 'Le titre ne doit pas dépasser 200 caractères.',
            'description.string' => 'Saisissez une description valide.',
            'description.max' => 'La description ne doit pas dépasser 10 000 caractères.',
            'priority.enum' => 'Choisissez une priorité de la liste.',
            'due_at.date_format' => 'Saisissez une date valide.',
            'due_at.after_or_equal' => 'Saisissez une date valide.',
            'customer_id.integer' => 'Choisissez un client de la liste.',
            'customer_id.exists' => 'Choisissez un client de la liste.',
        ];
    }
}
