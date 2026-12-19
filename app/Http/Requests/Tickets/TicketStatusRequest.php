<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Tickets\Enums\TicketStatus;
use App\Http\Requests\Tickets\Concerns\ResolvesVisibleTicket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Changement de statut d'un ticket (F10, R15, Q52, Q57 §2). La route exige
 * `tickets.change_status` (403 avant tout) ; le périmètre se résout d'abord
 * (404), puis la politique `changeStatus` (403), puis la valeur de
 * `TicketStatus` (422).
 */
class TicketStatusRequest extends FormRequest
{
    use ResolvesVisibleTicket;

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('changeStatus', $this->ticket());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Choisissez un statut de la liste.',
            'status.enum' => 'Choisissez un statut de la liste.',
        ];
    }

    public function status(): TicketStatus
    {
        return $this->enum('status', TicketStatus::class) ?? TicketStatus::New;
    }
}
