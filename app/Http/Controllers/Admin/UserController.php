<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\CreateUser;
use App\Domain\Identity\Actions\GeneratePassword;
use App\Domain\Identity\Actions\UpdateUser;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()->with(['role', 'teams:id'])->orderBy('name')->orderBy('id')->get();
        $teams = Team::query()->with(['members' => fn ($query) => $query->with('role')->orderBy('name')])
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/Users', [
            'tab' => $request->query('onglet') === 'equipes' ? 'teams' : 'users',
            'users' => $users->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->name->value,
                'roleLabel' => $user->role->name->label(),
                'teamIds' => $user->teams->pluck('id')->values()->all(),
                'isActive' => $user->is_active,
            ])->all(),
            'teams' => $teams->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'description' => $team->description,
                'members' => $team->members->map(fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'roleLabel' => $member->role->name->label(),
                ])->values()->all(),
            ])->all(),
            'roles' => array_map(fn (RoleName $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
            ], RoleName::cases()),
        ]);
    }

    public function store(StoreUserRequest $request, CreateUser $createUser, GeneratePassword $generatePassword): RedirectResponse
    {
        $user = $createUser->handle(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->roleName(),
            $request->teamIds(),
        );

        $password = $generatePassword->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Compte créé.']);
        Inertia::flash('generatedPassword', ['userName' => $user->name, 'password' => $password]);

        return to_route('admin.users.index');
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        $actor = $request->user();
        assert($actor instanceof User);

        $updateUser->handle(
            $actor,
            $user,
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->roleName(),
            $request->teamIds(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Compte enregistré.']);

        return to_route('admin.users.index');
    }
}
