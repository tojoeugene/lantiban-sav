<?php

namespace App\Domain\Conversations\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Events\ConversationPriorityChanged;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Change la priorité d'une conversation (F06, R25, Q46). La valeur demandée
 * est explicite : la ligne est verrouillée et relue, une valeur déjà en place
 * ne change rien (ni historique ni événement). Seule la priorité est écrite.
 */
class ChangeConversationPriority
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @return bool vrai quand la priorité a changé
     */
    public function handle(User $user, Conversation $conversation, ConversationPriority $to): bool
    {
        return DB::transaction(function () use ($user, $conversation, $to): bool {
            $row = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $from = $row->priority;

            if ($from === $to) {
                return false;
            }

            $row->priority = $to;
            $row->save();

            $this->activity->record($user, ActivityAction::ConversationPriorityChanged, $row, ['from' => $from->value, 'to' => $to->value]);

            ConversationPriorityChanged::dispatch($row->id);

            return true;
        });
    }
}
