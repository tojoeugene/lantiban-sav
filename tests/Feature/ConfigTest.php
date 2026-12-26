<?php

use App\Domain\Identity\Enums\RoleName;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('stores dates in UTC and displays them in the Antananarivo timezone', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC')
        ->and(config('sav.display_timezone'))->toBe('Indian/Antananarivo');
});

it('shares the display timezone with every Inertia page', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('app.displayTimezone', 'Indian/Antananarivo')
            ->where('auth.user', null));
});

it('runs the tests on PostgreSQL', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('sav_test');
});

it('seeds the five roles of docs/04', function () {
    expect(DB::table('roles')->orderBy('id')->pluck('name')->all())
        ->toBe(array_map(fn (RoleName $role) => $role->value, RoleName::cases()));
});

it('lets only the host of APP_URL open a realtime connection', function (string $url, array $origins) {
    $saved = $_SERVER;

    try {
        $_SERVER['APP_URL'] = $url;

        expect((require base_path('config/reverb.php'))['apps']['apps'][0]['allowed_origins'])
            ->toBe($origins)
            ->not->toContain('*');
    } finally {
        $_SERVER = $saved;
    }
})->with([
    'port left out' => ['https://sav.example.test:8443', ['sav.example.test']],
    'subdomain and path' => ['https://SAV.intranet.example.test/', ['sav.intranet.example.test']],
    'development' => ['http://localhost:8080', ['localhost']],
    'empty' => ['', []],
    'without a host' => ['sav.example.test', []],
]);

// Le client Reverb est créé au démarrage : avec `null`, l'application planterait
// avant que `sav:check-config` nomme le réglage manquant.
it('reads absent Reverb credentials as empty strings', function () {
    $names = ['REVERB_APP_KEY', 'REVERB_APP_SECRET', 'REVERB_APP_ID'];
    [$server, $env] = [$_SERVER, $_ENV];
    $process = array_combine($names, array_map(fn (string $name) => getenv($name), $names));

    try {
        foreach ($names as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        }

        $reverb = (require base_path('config/broadcasting.php'))['connections']['reverb'];

        expect([$reverb['key'], $reverb['secret'], $reverb['app_id']])->toBe(['', '', '']);
    } finally {
        [$_SERVER, $_ENV] = [$server, $env];

        foreach (array_filter($process, is_string(...)) as $name => $value) {
            putenv("{$name}={$value}");
        }
    }
});

it('takes the Telegram webhook base address from its own variable, else from APP_URL', function () {
    $read = fn (): ?string => (require base_path('config/sav.php'))['telegram']['webhook_base_url'];
    $saved = $_SERVER;

    try {
        $_SERVER['APP_URL'] = 'https://app.example.test';

        $_SERVER['TELEGRAM_WEBHOOK_BASE_URL'] = 'https://sav.example.test';
        expect($read())->toBe('https://sav.example.test');

        $_SERVER['TELEGRAM_WEBHOOK_BASE_URL'] = '';
        expect($read())->toBe('https://app.example.test');
    } finally {
        $_SERVER = $saved;
    }
});
