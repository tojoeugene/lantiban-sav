<?php

namespace App\Http\Controllers\Admin;

use App\Domain\CannedResponses\Actions\DeleteCannedResponse;
use App\Domain\CannedResponses\Actions\SaveCannedResponse;
use App\Domain\CannedResponses\Models\CannedResponse;
use App\Domain\CannedResponses\Queries\ListCannedResponses;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CannedResponseRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestion des réponses prédéfinies (F16, Q14, Q67) : permission
 * `canned_responses.manage`, par la route.
 */
class CannedResponseController extends Controller
{
    public function index(ListCannedResponses $list): Response
    {
        return Inertia::render('admin/CannedResponses', ['cannedResponses' => $list->handle()]);
    }

    public function store(CannedResponseRequest $request, SaveCannedResponse $save): RedirectResponse
    {
        $this->save($request, $save);

        return $this->done('Réponse créée.');
    }

    public function update(CannedResponseRequest $request, SaveCannedResponse $save): RedirectResponse
    {
        $this->save($request, $save);

        return $this->done('Réponse enregistrée.');
    }

    public function destroy(DeleteCannedResponse $delete, string $cannedResponse): RedirectResponse
    {
        $delete->handle(CannedResponse::query()->findOrFail($cannedResponse));

        return $this->done('Réponse supprimée.');
    }

    private function save(CannedResponseRequest $request, SaveCannedResponse $save): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $save->handle(
            $user,
            $request->currentResponse(),
            $request->string('title')->toString(),
            $request->string('content')->toString(),
        );
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.canned-responses.index');
    }
}
