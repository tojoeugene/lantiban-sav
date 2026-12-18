<?php

use App\Domain\Identity\Actions\UpdateUser;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function userPayload(array $overrides = []): array
{
    return [
        'name' => 'Hery Rakoto',
        'email' => 'hery@example.com',
        'role' => 'agent',
        'team_ids' => [],
        ...$overrides,
    ];
}

it('lists users, teams and roles for the administrator', function () {
    $admin = actingAsRole(RoleName::Admin);
    $support = Team::query()->create(['name' => 'Support']);
    $hery = User::factory()->create(['name' => 'Hery', 'email' => 'hery@example.com']);
    $hery->teams()->attach($support);

    $this->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->where('tab', 'users')
            ->has('users', 2)
            ->where('users', fn ($users) => collect($users)->contains(fn ($u) => $u['id'] === $hery->id
                && $u['role'] === 'agent' && $u['roleLabel'] === 'Agent relation client'
                && $u['teamIds'] === [$support->id] && $u['isActive'] === true)
                && collect($users)->doesntContain(fn ($u) => array_key_exists('password', $u)))
            ->where('teams.0.name', 'Support')
            ->where('teams.0.members.0.name', 'Hery')
            ->where('roles', collect(RoleName::cases())->map(fn (RoleName $r) => ['value' => $r->value, 'label' => $r->label()])->all())
            ->where('auth.user.id', $admin->id));
});

it('opens the teams tab from the query string', function () {
    actingAsRole(RoleName::Admin);

    $this->get(route('admin.users.index', ['onglet' => 'equipes']))
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'teams'));
});

it('creates an active account in two teams and flashes the one-time password', function () {
    actingAsRole(RoleName::Admin);
    $support = Team::query()->create(['name' => 'Support']);
    $logistics = Team::query()->create(['name' => 'Logistique']);

    $this->post(route('admin.users.store'), userPayload(['team_ids' => [$support->id, $logistics->id]]))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Compte créé.']);

    $hery = User::query()->where('email', 'hery@example.com')->firstOrFail();
    expect($hery->is_active)->toBeTrue()
        ->and($hery->role->name)->toBe(RoleName::Agent)
        ->and($hery->teams->pluck('id')->all())->toEqualCanonicalizing([$support->id, $logistics->id]);
});

it('stores the e-mail address in lowercase', function () {
    actingAsRole(RoleName::Admin);

    $this->post(route('admin.users.store'), userPayload(['email' => 'Hery@Example.COM']))
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'hery@example.com')->exists())->toBeTrue();
});

it('refuses an e-mail address already used, whatever its case', function (string $email) {
    actingAsRole(RoleName::Admin);
    User::factory()->create(['email' => 'hery@example.com']);
    $count = User::query()->count();

    $this->post(route('admin.users.store'), userPayload(['email' => $email]))
        ->assertSessionHasErrors(['email' => 'Cette adresse e-mail est déjà utilisée.']);

    expect(User::query()->count())->toBe($count);
})->with(['same case' => 'hery@example.com', 'other case' => 'HERY@Example.com']);

it('refuses a duplicate e-mail address when editing another account', function () {
    actingAsRole(RoleName::Admin);
    User::factory()->create(['email' => 'hery@example.com']);
    $fanja = User::factory()->create(['email' => 'fanja@example.com']);

    $this->put(route('admin.users.update', $fanja), userPayload(['name' => 'Fanja', 'email' => 'Hery@example.com']))
        ->assertSessionHasErrors(['email' => 'Cette adresse e-mail est déjà utilisée.']);

    expect($fanja->refresh()->email)->toBe('fanja@example.com');
});

it('lets an account keep its own e-mail address when editing', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create(['email' => 'hery@example.com']);

    $this->put(route('admin.users.update', $hery), userPayload(['name' => 'Hery R.']))
        ->assertSessionHasNoErrors();

    expect($hery->refresh()->name)->toBe('Hery R.');
});

it('validates name, e-mail, role and teams', function () {
    actingAsRole(RoleName::Admin);

    $this->post(route('admin.users.store'), ['name' => '', 'email' => 'nope', 'role' => 'boss', 'team_ids' => [999]])
        ->assertSessionHasErrors(['name', 'email', 'role', 'team_ids.0']);
});

it('edits name, e-mail, role and teams, and deletes the removed memberships', function () {
    actingAsRole(RoleName::Admin);
    $support = Team::query()->create(['name' => 'Support']);
    $logistics = Team::query()->create(['name' => 'Logistique']);
    $hery = User::factory()->create();
    $hery->teams()->attach([$support->id, $logistics->id]);

    $this->put(route('admin.users.update', $hery), userPayload([
        'name' => 'Hery R.',
        'email' => 'hery.r@example.com',
        'role' => 'supervisor',
        'team_ids' => [$logistics->id],
    ]))
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Compte enregistré.']);

    $hery->refresh();
    expect($hery->name)->toBe('Hery R.')
        ->and($hery->email)->toBe('hery.r@example.com')
        ->and($hery->role->name)->toBe(RoleName::Supervisor)
        ->and($hery->teams->pluck('id')->all())->toBe([$logistics->id]);
    $this->assertDatabaseMissing('team_members', ['team_id' => $support->id, 'user_id' => $hery->id]);
});

it('does not touch the password when editing an account', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create(['password' => 'correct-horse-battery-staple']);
    $hash = $hery->password;

    $this->put(route('admin.users.update', $hery), userPayload(['password' => 'hacked']));

    expect($hery->refresh()->password)->toBe($hash);
});

it('lets an administrator demote another administrator while two remain', function () {
    actingAsRole(RoleName::Admin);
    $other = User::factory()->admin()->create();

    $this->put(route('admin.users.update', $other), userPayload(['email' => $other->email, 'role' => 'agent']))
        ->assertSessionHasNoErrors();

    expect($other->refresh()->role->name)->toBe(RoleName::Agent);
});

it('refuses that an administrator demotes themselves', function () {
    $admin = actingAsRole(RoleName::Admin);
    User::factory()->admin()->create();

    $this->put(route('admin.users.update', $admin), userPayload(['email' => $admin->email, 'role' => 'agent']))
        ->assertSessionHasErrors(['role' => 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur.']);

    expect($admin->refresh()->role->name)->toBe(RoleName::Admin);
});

it('refuses to demote the last active administrator', function () {
    // Un administrateur désactivé ne compte pas : seul `$lastAdmin` reste actif.
    $lastAdmin = User::factory()->admin()->create();
    $disabledAdmin = User::factory()->admin()->inactive()->create();

    expect(fn () => app(UpdateUser::class)->handle(
        $disabledAdmin,
        $lastAdmin,
        $lastAdmin->name,
        $lastAdmin->email,
        RoleName::Agent,
        [],
    ))->toThrow(ValidationException::class, 'Impossible : l\'application doit garder au moins un administrateur actif.');

    expect($lastAdmin->refresh()->role->name)->toBe(RoleName::Admin);
});

it('lets a disabled administrator be demoted: only active administrators count', function () {
    User::factory()->admin()->create();
    $disabledAdmin = User::factory()->admin()->inactive()->create();
    $actor = User::factory()->admin()->create();

    app(UpdateUser::class)->handle($actor, $disabledAdmin, $disabledAdmin->name, $disabledAdmin->email, RoleName::Agent, []);

    expect($disabledAdmin->refresh()->role->name)->toBe(RoleName::Agent);
});
