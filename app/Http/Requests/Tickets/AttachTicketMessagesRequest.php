<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Models\Ticket;
use App\Http\Requests\Conversations\Concerns\ResolvesVisibleConversation;
use App\Http\Requests\Tickets\Concerns\ValidatesTicketMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Messages ajoutés à un ticket existant de la conversation (F09, R31, Q51 §7,
 * Q56 §1). La route exige `tickets.attach_messages` (403) ; la conversation
 * (404), puis le ticket — de cette conversation et du périmètre de
 * l'utilisateur, sinon 404 comme un ticket inconnu —, puis la politique
 * `attachMessages` (403), puis la saisie.
 */
class AttachTicketMessagesRequest extends FormRequest
{
    use ResolvesVisibleConversation;
    use ValidatesTicketMessages;

    private ?Ticket $resolvedTicket = null;

    public function authorize(): bool
    {
        $this->ticket();

        return Gate::forUser($this->user())->allows('attachMessages', $this->conversation());
    }

    public function ticket(): Ticket
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $this->resolvedTicket ??= Ticket::query()
            ->visibleTo($user)
            ->where('tickets.conversation_id', $this->conversation()->id)
            ->findOrFail((string) $this->route('ticket'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->messageIdRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->messageIdMessages();
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateMessageIds($validator)];
    }
}
