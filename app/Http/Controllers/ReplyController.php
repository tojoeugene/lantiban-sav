<?php

namespace App\Http\Controllers;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\ReplyToConversation;
use App\Domain\Messages\Actions\RetryReply;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Models\Message;
use App\Http\Requests\Conversations\ReplyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Réponses d'une conversation (F07). Les routes exigent `conversations.view`
 * puis `messages.reply` (403) ; la conversation se lit dans le périmètre (404)
 * et la politique `reply` est contrôlée (INV-1). Rien ici ne parle à Telegram :
 * l'envoi relève du job `SendPendingMessages`.
 */
class ReplyController extends Controller
{
    public function store(ReplyRequest $request, ReplyToConversation $reply, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $quoted = $request->filled('reply_to')
            ? Message::query()->whereKey($request->integer('reply_to'))->first()
            : null;

        $reply->handle($user, $request->conversation(), $request->string('content')->value(), $quoted, $request->outgoingFile(), $request->mentions());

        return back(fallback: route('conversations.show', $conversation));
    }

    public function retry(Request $request, RetryReply $retry, string $conversation, string $message): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $current = Conversation::query()->visibleTo($user)->findOrFail($conversation);
        Gate::forUser($user)->authorize('reply', $current);

        $reply = $current->messages()->where('direction', MessageDirection::Outgoing)->findOrFail($message);

        $retry->handle($user, $reply);

        return back(fallback: route('conversations.show', $conversation));
    }
}
