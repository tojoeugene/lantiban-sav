<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Les tests Feature et Unit tournent sur PostgreSQL (`sav_test`), jamais sur SQLite
| (INV-6), et repartent d'une base vide à chaque test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Un compte actif avec le rôle donné, connecté pour la suite du test.
 */
function actingAsRole(RoleName $role): User
{
    $user = User::factory()->withRole($role)->create();

    test()->actingAs($user);

    return $user;
}
