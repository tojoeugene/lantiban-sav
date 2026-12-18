<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('creates a team with an optional description', function () {
    actingAsRole(RoleName::Admin);

    $this->post(route('admin.teams.store'), ['name' => 'Support', 'description' => 'Relation client'])
        ->assertRedirect(route('admin.users.index', ['onglet' => 'equipes']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Équipe créée.']);

    $this->post(route('admin.teams.store'), ['name' => 'Logistique', 'description' => ''])
        ->assertSessionHasNoErrors();

    expect(Team::query()->where('name', 'Support')->value('description'))->toBe('Relation client')
        ->and(Team::query()->where('name', 'Logistique')->value('description'))->toBeNull();
});

it('refuses a duplicate team name, whatever its case', function (string $name) {
    actingAsRole(RoleName::Admin);
    Team::query()->create(['name' => 'Support']);

    $this->post(route('admin.teams.store'), ['name' => $name])
        ->assertSessionHasErrors(['name' => 'Une équipe porte déjà ce nom.']);

    expect(Team::query()->count())->toBe(1);
})->with(['same case' => 'Support', 'other case' => 'SUPPORT']);

it('requires a team name', function () {
    actingAsRole(RoleName::Admin);

    $this->post(route('admin.teams.store'), ['name' => ''])
        ->assertSessionHasErrors(['name' => 'Le nom de l\'équipe est obligatoire.']);
});

it('renames a team and keeps its own name valid', function () {
    actingAsRole(RoleName::Admin);
    $support = Team::query()->create(['name' => 'Support']);
    Team::query()->create(['name' => 'Logistique']);

    $this->put(route('admin.teams.update', $support), ['name' => 'Support', 'description' => 'Nouvelle description'])
        ->assertSessionHasNoErrors();
    expect($support->refresh()->description)->toBe('Nouvelle description');

    $this->put(route('admin.teams.update', $support), ['name' => 'Logistique'])
        ->assertSessionHasErrors(['name' => 'Une équipe porte déjà ce nom.']);

    $this->put(route('admin.teams.update', $support), ['name' => 'Assistance'])
        ->assertSessionHasNoErrors();
    expect($support->refresh()->name)->toBe('Assistance');
});

it('adds then removes a member, and a user can belong to several teams', function () {
    actingAsRole(RoleName::Admin);
    $support = Team::query()->create(['name' => 'Support']);
    $logistics = Team::query()->create(['name' => 'Logistique']);
    $hery = User::factory()->create();

    $this->post(route('admin.teams.members.store', [$support, $hery]))
        ->assertRedirect(route('admin.users.index', ['onglet' => 'equipes']));
    $this->post(route('admin.teams.members.store', [$logistics, $hery]));
    // Ajouter deux fois ne crée pas de doublon.
    $this->post(route('admin.teams.members.store', [$support, $hery]));

    expect($hery->teams()->pluck('teams.id')->all())->toEqualCanonicalizing([$support->id, $logistics->id])
        ->and($support->members()->count())->toBe(1);

    $this->delete(route('admin.teams.members.destroy', [$support, $hery]));

    expect($hery->teams()->pluck('teams.id')->all())->toBe([$logistics->id]);
});

it('enforces one membership per team and user in the database', function () {
    $support = Team::query()->create(['name' => 'Support']);
    $hery = User::factory()->create();
    $row = ['team_id' => $support->id, 'user_id' => $hery->id];

    DB::table('team_members')->insert($row);

    expect(fn () => DB::table('team_members')->insert($row))->toThrow(QueryException::class);
});

it('deletes memberships with their user or team', function () {
    $support = Team::query()->create(['name' => 'Support']);
    $hery = User::factory()->create();
    $support->members()->attach($hery);

    $support->delete();

    expect(DB::table('team_members')->count())->toBe(0);
});
