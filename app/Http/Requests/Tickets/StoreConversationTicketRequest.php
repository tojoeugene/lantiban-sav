<?php

namespace App\Http\Requests\Tickets;

use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use App\Http\Requests\Tickets\Concerns\ValidatesTicketMessages;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Ticket créé depuis des messages d'une conversation (F09, R31, Q51 §5, Q56).
 * La route exige `tickets.create` (403) ; le périmètre se résout d'abord (404),
 * puis la politique `createTicket` (403), puis la saisie : les champs du ticket
 * (Q51 §1) et 1 à 50 messages de cette conversation. Un refus n'enregistre rien
 * et ne consomme aucun numéro (Q55 §1).
 */
class StoreConversationTicketRequest extends StoreTicketRequest
{
    use ResolvesVisibleConversation;
    use ValidatesTicketMessages;

    public function authorize(): bool
    {
        // Périmètre (404) et politique d'abord, puis la permission des tags demandés (403).
        return Gate::forUser($this->user())->allows('createTicket', $this->conversation())
            && parent::authorize();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->messageIdRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), ...$this->messageIdMessages()];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => $this->validateMessageIds($validator),
        ];
    }
}
