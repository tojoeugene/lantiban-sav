<?php

namespace App\Http\Requests\Tags;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Tags\Actions\AttachTags;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout ou retrait d'un tag sur un élément (F13, Q66, Q76). La route exige
 * `tags.apply` (403) ; l'élément se résout ensuite dans le périmètre de
 * l'utilisateur (404), les fiches client et participant étant communes (Q04),
 * puis la saisie (INV-1).
 */
class ElementTagRequest extends FormRequest
{
    private ?Model $resolved = null;

    public function authorize(): bool
    {
        $this->element();

        return true;
    }

    public function element(): Model
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        $id = (string) $this->route('id');

        return $this->resolved ??= match ($this->route('element')) {
            'conversations' => Conversation::query()->visibleTo($user)->findOrFail($id),
            'tickets' => Ticket::query()->visibleTo($user)->findOrFail($id),
            'clients' => Customer::query()->findOrFail($id),
            'participants' => TelegramParticipant::query()->findOrFail($id),
            default => abort(404),
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        // Le format d'abord : un identifiant hors des bornes de PostgreSQL donnerait une erreur 500.
        return ['tag_id' => ['bail', 'required', 'regex:/^[1-9][0-9]{0,17}$/D', 'exists:tags,id']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tag_id.required' => AttachTags::UNKNOWN,
            'tag_id.regex' => AttachTags::UNKNOWN,
            'tag_id.exists' => AttachTags::UNKNOWN,
        ];
    }

    public function tagId(): int
    {
        return $this->integer('tag_id');
    }
}
