<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use App\Domain\Messages\SendThrottle;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Réessayer » : remet le même message en `pending` (Q41 §1). Le texte,
 * l'auteur et la date d'enregistrement ne changent pas ; la tentative, l'erreur
 * et le motif d'échec sont effacés. Une relance est une décision de l'agent :
 * R10 n'interdit que le renvoi automatique.
 */
class RetryReply
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly SendThrottle $throttle,
    ) {}

    public function handle(User $user, Message $message): void
    {
        DB::transaction(function () use ($user, $message): void {
            $locked = Message::query()->whereKey($message->id)->lockForUpdate()->first();

            if ($locked === null
                || $locked->direction !== MessageDirection::Outgoing
                || $locked->send_status !== SendStatus::Failed) {
                throw ValidationException::withMessages(['message' => "Cette réponse n'est plus en échec."]);
            }

            $locked->forceFill([
                'send_status' => SendStatus::Pending,
                'send_attempted_at' => null,
                'error_message' => null,
                'send_failure' => null,
            ])->save();

            $this->activity->record($user, ActivityAction::MessageRetried, $locked, ['conversation_id' => $locked->conversation_id]);
        });

        // Une relance repart avec un budget neuf de 3 nouvelles tentatives (Q45 §1).
        $this->throttle->forget($message->id);

        SendPendingMessages::dispatchFor($message);
    }
}
