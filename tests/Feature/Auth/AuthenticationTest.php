<?php

use App\Domain\Identity\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

const PASSWORD = 'correct-horse-battery-staple';

function loginAttempt(string $email, string $password): TestResponse
{
    return test()->from(route('login'))->post(route('login.store'), [
        'email' => $email,
        'password' => $password,
    ]);
}

it('renders the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
});

it('logs an active user in and redirects to the dashboard', function () {
    $user = User::factory()->create(['password' => PASSWORD]);

    loginAttempt($user->email, PASSWORD)->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
});

it('accepts the e-mail address whatever its case', function () {
    $user = User::factory()->create(['email' => 'hery@example.com', 'password' => PASSWORD]);

    loginAttempt('Hery@Example.COM', PASSWORD)->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
});

it('refuses an inactive account with the generic message', function () {
    $user = User::factory()->inactive()->create(['password' => PASSWORD]);

    loginAttempt($user->email, PASSWORD)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.']);

    $this->assertGuest();
});

it('gives the same error for an unknown e-mail and a wrong password', function () {
    $user = User::factory()->create(['password' => PASSWORD]);

    loginAttempt('unknown@example.com', PASSWORD)
        ->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.'])
        ->assertSessionDoesntHaveErrors('password');
    $this->assertGuest();

    loginAttempt($user->email, 'wrong-password')
        ->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.'])
        ->assertSessionDoesntHaveErrors('password');
    $this->assertGuest();
});

it('blocks the sixth attempt within a minute, even with the right password', function () {
    $this->freezeTime();
    $user = User::factory()->create(['password' => PASSWORD]);

    foreach (range(1, 5) as $attempt) {
        loginAttempt($user->email, 'wrong-password')
            ->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.']);
    }

    loginAttempt($user->email, PASSWORD)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Trop de tentatives. Réessayez dans 60 secondes.']);

    $this->assertGuest();
});

it('lets the user try again once the minute has passed', function () {
    $this->freezeTime();
    $user = User::factory()->create(['password' => PASSWORD]);

    foreach (range(1, 5) as $attempt) {
        loginAttempt($user->email, 'wrong-password');
    }

    $this->travel(61)->seconds();

    loginAttempt($user->email, PASSWORD)->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('sends an authenticated user away from the login page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('login'))
        ->assertRedirect('/');
});
