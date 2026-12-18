<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\DeactivateUser;
use App\Domain\Identity\Actions\ReactivateUser;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserActivationController extends Controller
{
    public function store(User $user, ReactivateUser $reactivateUser): RedirectResponse
    {
        $reactivateUser->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $user->name.' est réactivé.']);

        return to_route('admin.users.index');
    }

    public function destroy(Request $request, User $user, DeactivateUser $deactivateUser): RedirectResponse
    {
        $actor = $request->user();
        assert($actor instanceof User);

        $deactivateUser->handle($actor, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $user->name.' est désactivé.']);

        return to_route('admin.users.index');
    }
}
