<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Les cinq routes des bots, avec une méthode et un corps valide : le 403 doit
 * tomber avant toute validation, écriture ou appel à Telegram.
 *
 * @return array<string, array{0: string, 1: string, 2: bool, 3: array<string, mixed>}>
 */
function botRoutes(): array
{
    return [
        'bots.index' => ['get', 'admin.bots.index', false, []],
        'bots.store' => ['post', 'admin.bots.store', false, ['name' => 'Pirate', 'token' => '7000000009:HACK', 'default_team_id' => 1]],
        'bots.update' => ['put', 'admin.bots.update', true, ['name' => 'Piraté', 'default_team_id' => 1]],
        'bots.token.update' => ['put', 'admin.bots.token.update', true, ['token' => '7000000009:HACK']],
        'bots.verification.store' => ['post', 'admin.bots.verification.store', true, []],
    ];
}

/**
 * @return array<int, mixed>
 */
function botSnapshot(): array
{
    return DB::table('telegram_bots')->orderBy('id')->get()->toArray();
}

$botForbiddenRoles = [
    'supervisor' => RoleName::Supervisor,
    'agent' => RoleName::Agent,
    'intervenant' => RoleName::Intervenant,
    'observer' => RoleName::Observer,
];

foreach ($botForbiddenRoles as $label => $role) {
    it("answers 403 and changes nothing for the {$label} on every bot route", function () use ($role) {
        Http::fake();
        $bot = TelegramBot::factory()->create();
        actingAsRole($role);
        $before = botSnapshot();

        foreach (botRoutes() as [$method, $name, $needsBot, $body]) {
            $url = $needsBot ? route($name, $bot) : route($name);
            $this->{$method}($url, $body)->assertForbidden();
        }

        expect(botSnapshot())->toEqual($before)
            ->and(Team::query()->count())->toBe(1);
        Http::assertNothingSent();
    });
}

it('redirects a guest to the login page on every bot route', function () {
    $bot = TelegramBot::factory()->create();

    foreach (botRoutes() as [$method, $name, $needsBot, $body]) {
        $url = $needsBot ? route($name, $bot) : route($name);
        $this->{$method}($url, $body)->assertRedirect(route('login'));
    }
});

it('lets the administrator through', function () {
    actingAsRole(RoleName::Admin);

    $this->get(route('admin.bots.index'))->assertOk();
});

it('renders the French 403 page in the app shell for an Inertia request on a bot route', function () {
    $bot = TelegramBot::factory()->create();
    actingAsRole(RoleName::Agent);
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())];

    $this->get(route('admin.bots.index'), $headers)
        ->assertForbidden()
        ->assertJsonPath('component', 'errors/Forbidden')
        ->assertJsonMissingPath('props.bots');

    $this->post(route('admin.bots.verification.store', $bot), [], $headers)
        ->assertForbidden()
        ->assertJsonPath('component', 'errors/Forbidden');
});
