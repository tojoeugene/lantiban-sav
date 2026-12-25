<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\AddInternalNote;
use App\Http\Requests\Conversations\NoteRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Notes internes d'une conversation (F08). Les routes exigent
 * `conversations.view` puis `notes.create` (403) ; la conversation se lit dans
 * le périmètre (404) et la politique `addNote` est contrôlée (INV-1). Rien ici
 * ne parle à Telegram ni à la file (INV-2).
 */
class NoteController extends Controller
{
    public function store(NoteRequest $request, AddInternalNote $note, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $note->handle($user, $request->conversation(), $request->string('content')->value(), $request->mentions());

        return back(fallback: route('conversations.show', $conversation));
    }
}
