<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Teams\Actions\CreateTeam;
use App\Domain\Teams\Actions\UpdateTeam;
use App\Domain\Teams\Models\Team;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TeamRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class TeamController extends Controller
{
    public function store(TeamRequest $request, CreateTeam $createTeam): RedirectResponse
    {
        $createTeam->handle($request->string('name')->toString(), $request->description());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Équipe créée.']);

        return to_route('admin.users.index', ['onglet' => 'equipes']);
    }

    public function update(TeamRequest $request, Team $team, UpdateTeam $updateTeam): RedirectResponse
    {
        $updateTeam->handle($team, $request->string('name')->toString(), $request->description());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Équipe enregistrée.']);

        return to_route('admin.users.index', ['onglet' => 'equipes']);
    }
}
