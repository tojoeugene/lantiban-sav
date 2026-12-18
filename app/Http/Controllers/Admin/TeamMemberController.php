<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Models\User;
use App\Domain\Teams\Actions\AddTeamMember;
use App\Domain\Teams\Actions\RemoveTeamMember;
use App\Domain\Teams\Models\Team;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class TeamMemberController extends Controller
{
    public function store(Team $team, User $user, AddTeamMember $addTeamMember): RedirectResponse
    {
        $addTeamMember->handle($team, $user);

        return to_route('admin.users.index', ['onglet' => 'equipes']);
    }

    public function destroy(Team $team, User $user, RemoveTeamMember $removeTeamMember): RedirectResponse
    {
        $removeTeamMember->handle($team, $user);

        return to_route('admin.users.index', ['onglet' => 'equipes']);
    }
}
