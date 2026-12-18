<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\DB;

/**
 * Chaque route d'administration, avec sa méthode et un corps valide : le 403
 * doit tomber avant toute validation ou écriture.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function adminRoutes(): array
{
    return [
        'users.index' => ['get', 'admin.users.index', []],
        'users.store' => ['post', 'admin.users.store', ['name' => 'Nouveau', 'email' => 'nouveau@example.com', 'role' => 'agent']],
        'users.update' => ['put', 'admin.users.update', ['name' => 'Piraté', 'email' => 'pirate@example.com', 'role' => 'admin']],
        'users.password.store' => ['post', 'admin.users.password.store', []],
        'users.activation.store' => ['post', 'admin.users.activation.store', []],
        'users.activation.destroy' => ['delete', 'admin.users.activation.destroy', []],
        'teams.store' => ['post', 'admin.teams.store', ['name' => 'Équipe pirate']],
        'teams.update' => ['put', 'admin.teams.update', ['name' => 'Renommée']],
        'teams.members.store' => ['post', 'admin.teams.members.store', []],
        'teams.members.destroy' => ['delete', 'admin.teams.members.destroy', []],
    ];
}

/**
 * @return array<string, mixed>
 */
function snapshot(): array
{
    return [
        'users' => User::query()->orderBy('id')->get(['id', 'name', 'email', 'password', 'role_id', 'is_active'])->toArray(),
        'teams' => Team::query()->orderBy('id')->get()->toArray(),
        'members' => DB::table('team_members')->orderBy('id')->get()->toArray(),
    ];
}

function routeFor(string $name, User $target, Team $team): string
{
    return match (true) {
        str_starts_with($name, 'admin.teams.members') => route($name, [$team, $target]),
        str_starts_with($name, 'admin.teams.update') => route($name, $team),
        str_starts_with($name, 'admin.users.') && ! in_array($name, ['admin.users.index', 'admin.users.store'], true) => route($name, $target),
        default => route($name),
    };
}

$forbiddenRoles = [
    'supervisor' => RoleName::Supervisor,
    'agent' => RoleName::Agent,
    'intervenant' => RoleName::Intervenant,
    'observer' => RoleName::Observer,
];

foreach ($forbiddenRoles as $label => $role) {
    it("answers 403 and changes nothing for the {$label} on every admin route", function () use ($role) {
        $target = User::factory()->create();
        $team = Team::query()->create(['name' => 'Support']);
        $team->members()->attach($target);
        actingAsRole($role);
        $before = snapshot();

        foreach (adminRoutes() as $key => [$method, $name, $body]) {
            $this->{$method}(routeFor($name, $target, $team), $body)->assertForbidden();
        }

        expect(snapshot())->toEqual($before);
    });
}

it('redirects a guest to the login page on every admin route', function () {
    $target = User::factory()->create();
    $team = Team::query()->create(['name' => 'Support']);

    foreach (adminRoutes() as [$method, $name, $body]) {
        $this->{$method}(routeFor($name, $target, $team), $body)->assertRedirect(route('login'));
    }
});

it('renders the French 403 page in the app shell for an Inertia request', function () {
    actingAsRole(RoleName::Agent);

    $response = $this->get(route('admin.users.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())])
        ->assertForbidden()
        ->assertJsonPath('component', 'errors/Forbidden')
        ->assertJsonMissingPath('props.users')
        ->assertJsonPath('props.auth.user.name', auth()->user()->name);

    expect($response->json('props.auth.permissions'))->not->toContain('users.manage');
});

it('keeps the Blade 403 view, with the same wording, for a plain request', function () {
    actingAsRole(RoleName::Agent);

    $this->get(route('admin.users.index'))
        ->assertForbidden()
        ->assertSee('Vous n\'avez pas accès à cette page.')
        ->assertSee('Retour au tableau de bord');
});

it('lets the administrator through', function () {
    actingAsRole(RoleName::Admin);

    $this->get(route('admin.users.index'))->assertOk();
});
