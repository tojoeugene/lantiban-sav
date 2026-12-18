<?php

use App\Domain\Identity\Actions\DeactivateUser;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function openSession(User $user, string $id = 'session-1'): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => 'x',
        'last_activity' => time(),
    ]);
}

it('deactivates an account and deletes all of its open sessions', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();
    $fanja = User::factory()->create();
    openSession($hery, 'hery-1');
    openSession($hery, 'hery-2');
    openSession($fanja, 'fanja-1');

    $this->delete(route('admin.users.activation.destroy', $hery))
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => $hery->name.' est désactivé.']);

    expect($hery->refresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $hery->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $fanja->id)->count())->toBe(1);
});

it('treats a request without session, after the sessions rows are deleted, as a guest', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();
    openSession($hery);

    $this->delete(route('admin.users.activation.destroy', $hery));
    $this->flushSession();
    auth()->forgetGuards();

    $this->get('/')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('refuses a new login for a deactivated account with the generic message', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create(['email' => 'hery@example.com', 'password' => 'correct-horse-battery-staple']);

    $this->delete(route('admin.users.activation.destroy', $hery));
    auth()->logout();
    $this->flushSession();

    loginAttempt('hery@example.com', 'correct-horse-battery-staple')
        ->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.']);
    $this->assertGuest();
});

it('lets a reactivated account log in again', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->inactive()->create(['email' => 'hery@example.com', 'password' => 'correct-horse-battery-staple']);

    $this->post(route('admin.users.activation.store', $hery))
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => $hery->name.' est réactivé.']);
    expect($hery->refresh()->is_active)->toBeTrue();

    auth()->logout();
    $this->flushSession();

    loginAttempt('hery@example.com', 'correct-horse-battery-staple')->assertRedirect('/');
    $this->assertAuthenticatedAs($hery);
});

it('refuses that an administrator deactivates their own account', function () {
    $admin = actingAsRole(RoleName::Admin);
    User::factory()->admin()->create();
    openSession($admin);

    $this->delete(route('admin.users.activation.destroy', $admin))
        ->assertSessionHasErrors(['user' => 'Vous ne pouvez pas désactiver votre propre compte.']);

    expect($admin->refresh()->is_active)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $admin->id)->count())->toBe(1);
});

it('refuses that the only administrator deactivates their own account', function () {
    $admin = actingAsRole(RoleName::Admin);

    $this->delete(route('admin.users.activation.destroy', $admin))
        ->assertSessionHasErrors('user');

    expect($admin->refresh()->is_active)->toBeTrue();
});

it('refuses to deactivate the last active administrator', function () {
    $lastAdmin = User::factory()->admin()->create();
    $disabledAdmin = User::factory()->admin()->inactive()->create();
    openSession($lastAdmin);

    expect(fn () => app(DeactivateUser::class)->handle($disabledAdmin, $lastAdmin))
        ->toThrow(ValidationException::class, 'Impossible : l\'application doit garder au moins un administrateur actif.');

    expect($lastAdmin->refresh()->is_active)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $lastAdmin->id)->count())->toBe(1);
});

it('lets one administrator deactivate another while two are active', function () {
    actingAsRole(RoleName::Admin);
    $other = User::factory()->admin()->create();

    $this->delete(route('admin.users.activation.destroy', $other))->assertSessionHasNoErrors();

    expect($other->refresh()->is_active)->toBeFalse();
});
