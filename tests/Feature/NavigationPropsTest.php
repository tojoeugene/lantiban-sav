<?php

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\RolePermissions;
use Inertia\Testing\AssertableInertia as Assert;

it('shares no permission with a guest', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', []));
});

it('shares the permission values of the signed-in user', function (RoleName $role) {
    actingAsRole($role);

    $expected = array_map(fn (Permission $permission) => $permission->value, RolePermissions::for($role));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->sort()->values()->all()
                === collect($expected)->sort()->values()->all()));
})->with(RoleName::cases());

it('lets only users.manage see the administration entry', function () {
    actingAsRole(RoleName::Agent);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => ! in_array(Permission::UsersManage->value, $permissions->all())));

    actingAsRole(RoleName::Admin);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => in_array(Permission::UsersManage->value, $permissions->all())));
});

it('lets only bots.manage see the Telegram bots entry', function () {
    actingAsRole(RoleName::Agent);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => ! in_array(Permission::BotsManage->value, $permissions->all())));

    actingAsRole(RoleName::Admin);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => in_array(Permission::BotsManage->value, $permissions->all())));
});

it('lets only conversations.view see the conversations entry and its counter', function () {
    $intervenant = actingAsRole(RoleName::Intervenant);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => ! in_array(Permission::ConversationsView->value, $permissions->all()))
            ->where('navigation.openConversations', null));

    foreach ([RoleName::Observer, RoleName::Agent, RoleName::Supervisor, RoleName::Admin] as $role) {
        actingAsRole($role);
        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', fn ($permissions) => in_array(Permission::ConversationsView->value, $permissions->all()))
                ->where('navigation.openConversations', 0));
    }
});

it('shares a null counter with a guest', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('navigation.openConversations', null));
});

it('shares a zero ticket counter with every role and null with a guest', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('navigation.openTickets', null));

    foreach (RoleName::cases() as $role) {
        actingAsRole($role);
        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('navigation.openTickets', 0));
    }
});
