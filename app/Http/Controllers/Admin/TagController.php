<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Tags\Actions\DeleteTag;
use App\Domain\Tags\Actions\SaveTag;
use App\Domain\Tags\Models\Tag;
use App\Domain\Tags\Queries\ListTags;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TagRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestion des tags (F13, Q15, Q66) : permission `tags.manage`, par la route.
 */
class TagController extends Controller
{
    public function index(ListTags $list): Response
    {
        return Inertia::render('admin/Tags', ['tags' => $list->withUses()]);
    }

    public function store(TagRequest $request, SaveTag $save): RedirectResponse
    {
        $save->handle(null, $request->string('name')->toString());

        return $this->done('Tag créé.');
    }

    public function update(TagRequest $request, SaveTag $save): RedirectResponse
    {
        $save->handle($request->currentTag(), $request->string('name')->toString());

        return $this->done('Tag enregistré.');
    }

    public function destroy(DeleteTag $delete, string $tag): RedirectResponse
    {
        $delete->handle(Tag::query()->findOrFail($tag));

        return $this->done('Tag supprimé.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.tags.index');
    }
}
