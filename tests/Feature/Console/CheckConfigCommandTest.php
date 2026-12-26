<?php

use App\Console\Commands\CheckConfigCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Contrôle de la configuration avant le démarrage d'un conteneur (docs/05 §9).
// Toutes les valeurs portent un marqueur : aucune ne doit sortir (INV-4).
const CONFIG_MARKER = 'zz-marker';

beforeEach(function () {
    config(array_fill_keys(array_values(CheckConfigCommand::REQUIRED), CONFIG_MARKER));
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://'.CONFIG_MARKER.'.example.test',
        'session.secure' => true,
        'session.encrypt' => true,
    ]);
});

/**
 * @return array{0: int, 1: string}
 */
function checkConfig(): array
{
    $code = Artisan::call('sav:check-config');

    return [$code, Artisan::output()];
}

it('requires exactly the listed settings', function () {
    expect(array_keys(CheckConfigCommand::REQUIRED))->toBe([
        'APP_KEY', 'APP_URL', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
        'REDIS_HOST', 'REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET', 'REVERB_HOST',
    ]);
});

it('stays silent and leaves the database alone when the configuration is correct', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    expect(checkConfig())->toBe([0, ''])
        ->and($queries)->toBe([]);
});

it('refuses an empty required setting and names it', function (string $variable, mixed $empty) {
    config([CheckConfigCommand::REQUIRED[$variable] => $empty]);

    [$code, $output] = checkConfig();

    expect($code)->not->toBe(0)
        ->and($output)->toContain("- {$variable} est vide.")
        ->not->toContain(CONFIG_MARKER);

    // Avec le tiret : « APP_KEY » est aussi la fin de « REVERB_APP_KEY ».
    foreach (array_diff(array_keys(CheckConfigCommand::REQUIRED), [$variable]) as $other) {
        expect($output)->not->toContain("- {$other} est vide.");
    }
})->with(array_keys(CheckConfigCommand::REQUIRED))->with(['empty string' => '', 'null' => null]);

it('lists every empty setting, not only the first', function () {
    config([
        CheckConfigCommand::REQUIRED['APP_KEY'] => '',
        CheckConfigCommand::REQUIRED['REVERB_APP_SECRET'] => '',
    ]);

    [$code, $output] = checkConfig();

    expect($code)->not->toBe(0)
        ->and($output)->toContain('APP_KEY est vide.')
        ->toContain('REVERB_APP_SECRET est vide.')
        ->not->toContain(CONFIG_MARKER);
});

it('refuses a dangerous mode and names the variable', function (string $key, mixed $value, string $variable) {
    config([$key => $value]);

    [$code, $output] = checkConfig();

    expect($code)->not->toBe(0)
        ->and($output)->toContain($variable.' doit')
        ->not->toContain(CONFIG_MARKER);
})->with([
    'debug' => ['app.debug', true, 'APP_DEBUG'],
    'local environment' => ['app.env', 'local', 'APP_ENV'],
    'unknown environment' => ['app.env', CONFIG_MARKER, 'APP_ENV'],
    'plain HTTP' => ['app.url', 'http://'.CONFIG_MARKER.'.example.test', 'APP_URL'],
    'address without a scheme' => ['app.url', CONFIG_MARKER.'.example.test', 'APP_URL'],
    'address without a host' => ['app.url', 'https://', 'APP_URL'],
    'cookie not secure' => ['session.secure', null, 'SESSION_SECURE_COOKIE'],
    'cookie secure disabled' => ['session.secure', false, 'SESSION_SECURE_COOKIE'],
    'session not encrypted' => ['session.encrypt', false, 'SESSION_ENCRYPT'],
]);
