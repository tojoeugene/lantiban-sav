<?php

use App\Domain\Identity\Actions\GeneratePassword;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

const OLD_PASSWORD = 'correct-horse-battery-staple';

/**
 * Le mot de passe affiché une seule fois, lu dans le flash de la session.
 */
function flashedPassword(): string
{
    $flash = app('session.store')->get(SessionKey::FLASH_DATA);

    return $flash['generatedPassword']['password'];
}

it('generates a 16-character password, shown once through the session flash', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create(['name' => 'Hery', 'password' => OLD_PASSWORD]);

    $this->post(route('admin.users.password.store', $hery))
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('generatedPassword.userName', 'Hery');

    $password = flashedPassword();

    expect($password)->toHaveLength(16)
        ->and(Hash::check($password, $hery->refresh()->password))->toBeTrue()
        ->and(Hash::check(OLD_PASSWORD, $hery->password))->toBeFalse()
        ->and($hery->password)->not->toContain($password);
});

it('generates a different password each time', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();

    $this->post(route('admin.users.password.store', $hery));
    $first = flashedPassword();
    $this->post(route('admin.users.password.store', $hery));

    expect(flashedPassword())->not->toBe($first);
});

it('refuses the old password at login and accepts the new one', function () {
    $this->actingAs($admin = User::factory()->admin()->create());
    $hery = User::factory()->create(['email' => 'hery@example.com', 'password' => OLD_PASSWORD]);

    $this->post(route('admin.users.password.store', $hery));
    $password = flashedPassword();

    auth()->logout();
    $this->flushSession();

    loginAttempt('hery@example.com', OLD_PASSWORD)->assertSessionHasErrors('email');
    $this->assertGuest();

    loginAttempt('hery@example.com', $password)->assertRedirect('/');
    $this->assertAuthenticatedAs($hery);
    expect($admin->exists)->toBeTrue();
});

it('shows the password on the next page only: not on the following load, nor in the props', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();

    $this->post(route('admin.users.password.store', $hery));
    $password = flashedPassword();

    $first = $this->get(route('admin.users.index'));
    $first->assertInertia(fn (Assert $page) => $page
        ->hasFlash('generatedPassword.password', $password)
        ->where('users', fn ($users) => ! str_contains(json_encode($users), $password)));

    $this->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->missingFlash('generatedPassword'))
        ->assertDontSee($password);
});

it('never writes the generated password to the logs', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();
    $logs = storage_path('logs');
    $before = collect(glob($logs.'/*.log') ?: [])->mapWithKeys(fn ($f) => [$f => filesize($f)]);

    $this->post(route('admin.users.password.store', $hery));
    $password = flashedPassword();
    $this->get(route('admin.users.index'));

    foreach (glob($logs.'/*.log') ?: [] as $file) {
        $newBytes = substr((string) file_get_contents($file), (int) ($before[$file] ?? 0));
        expect($newBytes)->not->toContain($password);
    }
});

it('creates an account with a password to hand over, flashed once', function () {
    actingAsRole(RoleName::Admin);

    $this->post(route('admin.users.store'), ['name' => 'Hery', 'email' => 'hery@example.com', 'role' => 'agent'])
        ->assertInertiaFlash('generatedPassword.userName', 'Hery');

    $password = flashedPassword();
    expect($password)->toHaveLength(16)
        ->and(Hash::check($password, User::query()->where('email', 'hery@example.com')->value('password')))->toBeTrue();
});

it('encrypts the session so the flashed password is not readable in storage', function () {
    // Le défaut du code est false (composer install démarre sans .env) :
    // c'est .env.example, copié à l'installation, qui impose le chiffrement.
    expect(file_get_contents(base_path('.env.example')))->toMatch('/^SESSION_ENCRYPT=true\r?$/m')
        ->and(config('session.encrypt'))->toBeTruthy();
});

it('always generates a password with an uppercase and a lowercase letter', function () {
    actingAsRole(RoleName::Admin);
    $hery = User::factory()->create();

    foreach (range(1, 200) as $i) {
        $password = app(GeneratePassword::class)->handle($hery);

        expect($password)->toHaveLength(16)
            ->and(preg_match('/\p{Lu}/u', $password))->toBe(1)
            ->and(preg_match('/\p{Ll}/u', $password))->toBe(1);
    }
});
