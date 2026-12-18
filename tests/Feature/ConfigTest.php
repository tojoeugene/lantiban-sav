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
