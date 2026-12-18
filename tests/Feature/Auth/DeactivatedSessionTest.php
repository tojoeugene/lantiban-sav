<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('logs a deactivated account out on its next request', function () {
    $hery = User::factory()->create();
    $this->actingAs($hery)->get('/')->assertOk();

    $hery->forceFill(['is_active' => false])->save();

    $this->get('/')
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('status', 'Votre compte a été désactivé.');

    $this->assertGuest();
});

it('shows the message on the login page, once', function () {
    $hery = User::factory()->inactive()->create();

    $this->actingAs($hery)->get('/');

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->hasFlash('status', 'Votre compte a été désactivé.'));

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->missingFlash('status'));
});

it('cuts the session of a deactivated administrator on an Inertia write request', function () {
    $deactivatedAdmin = User::factory()->admin()->inactive()->create();
    $other = User::factory()->create(['name' => 'Fanja', 'email' => 'fanja@example.com']);

    $this->actingAs($deactivatedAdmin)
        ->put(route('admin.users.update', $other), [
            'name' => 'Piraté',
            'email' => 'pirate@example.com',
            'role' => 'admin',
        ], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('status', 'Votre compte a été désactivé.');

    $this->assertGuest();
    expect($other->refresh()->only('name', 'email'))->toBe(['name' => 'Fanja', 'email' => 'fanja@example.com'])
        ->and($other->role->name)->toBe(RoleName::Agent);
});

it('leaves an active account alone', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertOk();
});
