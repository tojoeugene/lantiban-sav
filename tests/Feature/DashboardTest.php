<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects a guest to the login page', function () {
    $this->get('/')->assertRedirect('/login');
});

it('shows the dashboard with the current UTC time and the display timezone', function () {
    Date::setTestNow('2026-01-01 10:00:00');
    $user = User::factory()->create(['name' => 'Hery Rakoto', 'email' => 'hery@example.com']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('now', '2026-01-01T10:00:00Z')
            ->where('app.displayTimezone', 'Indian/Antananarivo')
            ->where('auth.user', [
                'id' => $user->id,
                'name' => 'Hery Rakoto',
                'email' => 'hery@example.com',
            ]));
});
