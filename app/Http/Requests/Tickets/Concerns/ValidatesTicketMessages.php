<?php

namespace App\Http\Requests\Tickets\Concerns;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Models\Message;
use Illuminate\Validation\Validator;

/**
 * Messages choisis pour un ticket (Q51 §6, Q56 §1) : de 1 à 50 identifiants
 * distincts, tous des messages entrants ou des réponses visibles de la
 * conversation de la route (R31). Refusé ici, avant la transaction, pour ne
 * rien enregistrer ni consommer de numéro. Le texte est le même quelle que soit
 * la cause d'un refus : l'interface ne dit pas quel message existe.
 *
 * @method Conversation conversation()
 * @method User|null user()
 */
trait ValidatesTicketMessages
{
    private const MESSAGES_REFUSED = 'Ces messages ne peuvent pas être liés à un ticket.';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function messageIdRules(): array
    {
        return [
            'message_ids' => ['required', 'array', 'min:1', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messageIdMessages(): array
    {
        return [
            'message_ids.required' => 'Choisissez au moins un message.',
            'message_ids.min' => 'Choisissez au moins un message.',
            'message_ids.max' => 'Choisissez 50 messages au plus.',
            'message_ids.array' => self::MESSAGES_REFUSED,
        ];
    }

    protected function validateMessageIds(Validator $validator): void
    {
        if ($validator->errors()->has('message_ids')) {
            return;
        }

        $user = $this->user();
        $raw = array_values((array) $this->input('message_ids', []));
        $ids = [];

        // Des entiers positifs et distincts : sinon un seul refus, sans dire lequel (Q56 §1).
        foreach ($raw as $value) {
            if (! (is_int($value) && $value > 0) && ! (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/', $value) === 1)) {
                $validator->errors()->add('message_ids', self::MESSAGES_REFUSED);

                return;
            }

            $ids[] = (int) $value;
        }

        if (count(array_unique($ids)) !== count($ids)) {
            $validator->errors()->add('message_ids', self::MESSAGES_REFUSED);

            return;
        }

        $valid = $user instanceof User && Message::query()
            ->inVisibleConversations($user)
            ->withoutNotes()
            ->where('messages.conversation_id', $this->conversation()->id)
            ->whereKey($ids)
            ->count() === count($ids);

        if (! $valid) {
            $validator->errors()->add('message_ids', self::MESSAGES_REFUSED);
        }
    }

    /**
     * @return list<int>
     */
    public function messageIds(): array
    {
        $ids = array_map('intval', array_values((array) $this->input('message_ids', [])));
        sort($ids);

        return $ids;
    }
}
