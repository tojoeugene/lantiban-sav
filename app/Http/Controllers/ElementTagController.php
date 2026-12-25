<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Tags\Actions\AttachTags;
use App\Domain\Tags\Actions\DetachTag;
use App\Http\Requests\Tags\ElementTagRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Tags d'une conversation, d'un ticket, d'un client ou d'un participant (F13,
 * Q66). Rien ici ne parle à Telegram, à la file ni au temps réel.
 */
class ElementTagController extends Controller
{
    /** Page de détail de chaque segment d'élément, pour le retour sans page d'origine. */
    private const PAGES = [
        'conversations' => 'conversations.show',
        'tickets' => 'tickets.show',
        'clients' => 'customers.show',
        'participants' => 'participants.show',
    ];

    public function store(ElementTagRequest $request, AttachTags $attach): RedirectResponse
    {
        $attach->handle($this->user($request), $request->element(), [$request->tagId()]);

        return $this->backToElement($request);
    }

    public function destroy(ElementTagRequest $request, DetachTag $detach, string $element, string $id, string $tag): RedirectResponse
    {
        $detach->handle($this->user($request), $request->element(), (int) $tag);

        return $this->backToElement($request);
    }

    private function backToElement(ElementTagRequest $request): RedirectResponse
    {
        return back(fallback: route(self::PAGES[(string) $request->route('element')], $request->element()->getKey()));
    }

    private function user(ElementTagRequest $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
