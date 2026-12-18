<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

const ADMIN_PASSWORD = 'Un-mot-de-passe-solide-42';

function createAdmin(string $email, string $password = ADMIN_PASSWORD, ?string $confirmation = null): PendingCommand
{
    return test()->artisan('sav:create-admin')
        ->expectsQuestion('Nom', 'Hery Rakoto')
        ->expectsQuestion('Adresse e-mail', $email)
        ->expectsQuestion('Mot de passe', $password)
        ->expectsQuestion('Confirmez le mot de passe', $confirmation ?? $password);
}

it('creates an active administrator without printing the password', function () {
    createAdmin('Hery@Example.com')
        ->expectsOutput('Administrateur créé : hery@example.com')
        ->doesntExpectOutputToContain(ADMIN_PASSWORD)
        ->assertSuccessful();

    $user = User::query()->with('role')->sole();

    expect($user->name)->toBe('Hery Rakoto')
        ->and($user->email)->toBe('hery@example.com')
        ->and($user->is_active)->toBeTrue()
        ->and($user->role->name)->toBe(RoleName::Admin)
        ->and($user->password)->not->toBe(ADMIN_PASSWORD)
        ->and(Hash::check(ADMIN_PASSWORD, $user->password))->toBeTrue();
});

it('refuses an e-mail address that is already used', function () {
    User::factory()->create(['email' => 'hery@example.com']);

    createAdmin('hery@example.com')
        ->expectsOutputToContain('Cette adresse e-mail est déjà utilisée.')
        ->expectsOutput('Aucun compte n\'a été créé.')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('refuses an invalid e-mail address', function () {
    createAdmin('not-an-email')
        ->expectsOutputToContain('Le champ adresse e-mail doit être une adresse e-mail valide.')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('refuses a confirmation that does not match', function () {
    createAdmin('hery@example.com', ADMIN_PASSWORD, 'autre-chose-123')
        ->expectsOutputToContain('La confirmation du champ mot de passe ne correspond pas.')
        ->doesntExpectOutputToContain(ADMIN_PASSWORD)
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
