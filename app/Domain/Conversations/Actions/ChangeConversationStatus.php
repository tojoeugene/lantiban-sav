<?php

namespace App\Domain\Conversations\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Events\ConversationClosed;
use App\Domain\Conversations\Events\ConversationReopened;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ferme ou rouvre une conversation à la demande d'un agent (F06, R25, Q46).
 * La valeur demandée est explicite : la ligne est verrouillée et relue, une
 * valeur déjà en place ne change rien (ni historique ni événement). Seul le
 * statut est écrit : ni non-lus, ni réponses, ni affectation.
 */
class ChangeConversationStatus
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @return bool vrai quand le statut a changé
     */
    public function handle(User $user, Conversation $conversation, ConversationStatus $to): bool
    {
        return DB::transaction(function () use ($user, $conversation, $to): bool {
            $row = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $from = $row->status;

            if ($from === $to) {
                return false;
            }

            $row->status = $to;
            $row->save();

            $closed = $to === ConversationStatus::Closed;
            $this->activity->record(
                $user,
                $closed ? ActivityAction::ConversationClosed : ActivityAction::ConversationReopened,
                $row,
                ['from' => $from->value, 'to' => $to->value],
            );

            if ($closed) {
                ConversationClosed::dispatch($row->id);
            } else {
                ConversationReopened::dispatch($row->id);
            }

            return true;
        });
    }
}
