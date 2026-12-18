<?php

namespace App\Http\Controllers;

use App\Domain\Conversations\Actions\ChangeConversationPriority;
use App\Domain\Conversations\Actions\ChangeConversationStatus;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Models\User;
use App\Http\Requests\Conversations\ConversationPriorityRequest;
use App\Http\Requests\Conversations\ConversationStatusRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Statut et priorité d'une conversation (F06, R25, Q46). Les routes exigent
 * `conversations.view` puis `conversations.update` (403) ; la conversation se
 * lit dans le périmètre (404) et la politique `update` est contrôlée (INV-1).
 */
class ConversationStateController extends Controller
{
    public function updateStatus(ConversationStatusRequest $request, ChangeConversationStatus $change, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $to = ConversationStatus::from($request->string('status')->value());

        if ($change->handle($user, $request->conversation(), $to)) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $to === ConversationStatus::Closed
                    ? 'Conversation fermée. Elle se rouvrira au prochain message du client.'
                    : 'Conversation rouverte.',
            ]);
        }

        return back(fallback: route('conversations.show', $conversation));
    }

    public function updatePriority(ConversationPriorityRequest $request, ChangeConversationPriority $change, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $change->handle($user, $request->conversation(), ConversationPriority::from($request->string('priority')->value()));

        return back(fallback: route('conversations.show', $conversation));
    }
}
