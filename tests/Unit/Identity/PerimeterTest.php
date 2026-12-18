<?php

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;

it('gives the administrator a global perimeter and nobody else', function (RoleName $role, bool $global) {
    $user = User::factory()->withRole($role)->create();

    expect(Perimeter::for($user)->globalFor(Permission::ConversationsViewAll))->toBe($global)
        ->and(Perimeter::for($user)->globalFor(Permission::TicketsViewAll))->toBe($global);
})->with([
    'admin' => [RoleName::Admin, true],
    'supervisor' => [RoleName::Supervisor, false],
    'agent' => [RoleName::Agent, false],
    'intervenant' => [RoleName::Intervenant, false],
    'observer' => [RoleName::Observer, false],
]);

it('lists the teams of the user and no other', function () {
    $support = Team::query()->create(['name' => 'Support']);
    $logistics = Team::query()->create(['name' => 'Logistique']);
    Team::query()->create(['name' => 'Direction']);
    $hery = User::factory()->create();
    $hery->teams()->attach([$support->id, $logistics->id]);

    expect(Perimeter::for($hery)->teamIds())->toEqualCanonicalizing([$support->id, $logistics->id]);
});

it('returns no team for a user without membership', function () {
    expect(Perimeter::for(User::factory()->create())->teamIds())->toBe([]);
});
