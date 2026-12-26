<?php

use App\Console\DiskUsage;
use App\Console\Heartbeat;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\FetchTelegramAttachment;
use App\Jobs\Telegram\ProcessUpdate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Contrôle d'état (E06-REQ-17 et 18, Q82) et signes de vie des workers.

/** @var array<string, string> */
const HEALTHY_LINES = [
    'Base de données' => 'OK',
    'Redis' => 'OK',
    'Reverb' => 'OK',
    'queue-telegram' => 'OK',
    'queue-default' => 'OK',
    'scheduler' => 'OK',
    'Sauvegarde' => 'OK, dernière réussite le 26/12/2026 à 02:00',
    'Disque' => '42 % utilisé',
    'Échecs' => 'aucun',
];

function fakeDisk(?int $percent): void
{
    app()->instance(DiskUsage::class, new class($percent) extends DiskUsage
    {
        public function __construct(private readonly ?int $value) {}

        public function percent(string $path): ?int
        {
            return $this->value;
        }
    });
}

/**
 * @param  array<string, string>  $faults  libellé => texte attendu à la place de la ligne saine
 */
function expectHealth(array $faults = [], int $code = 1): void
{
    $lines = array_map(
        fn (string $label, string $text): string => "{$label} : {$text}",
        array_keys(HEALTHY_LINES),
        array_values([...HEALTHY_LINES, ...$faults]),
    );

    expect(Artisan::call('sav:health'))->toBe($code)
        ->and(explode("\n", str_replace("\r", '', trim(Artisan::output()))))->toBe($lines);
}

function failedJob(string $class): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'redis',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => $class, 'data' => ['command' => "\0*\0zz-secret-4471"]]),
        'exception' => 'RuntimeException: zz-secret-4471',
        'failed_at' => now(),
    ]);
}

beforeEach(function () {
    // 02:00 le 26 à Madagascar : la date s'affiche dans ce fuseau (INV-5).
    $this->travelTo('2026-12-25 23:00:00 UTC');
    $this->reverb = fn () => Http::response(['health' => 'OK']);
    config(['reverb.apps.apps.0.options' => ['host' => 'reverb.test', 'port' => 8080, 'scheme' => 'http']]);
    Http::fake(['http://reverb.test:8080/up' => fn () => (test()->reverb)()]);
    fakeDisk(42);
    Heartbeat::beat('telegram-inbound', 'default', Heartbeat::SCHEDULER, Heartbeat::BACKUP);
});

it('prints one line per component and succeeds when all is well', function () {
    expectHealth(code: 0);
});

it('names the database when it does not answer, and does not check the failures', function () {
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        expectHealth([
            'Base de données' => 'ne répond pas',
            'Échecs' => 'non vérifié (base de données indisponible)',
        ]);
    } finally {
        config(['database.default' => $default]);
    }
});

it('names Redis when it does not answer, and does not check the heartbeats', function () {
    config(['database.redis.default.port' => 1]);

    expectHealth([
        'Redis' => 'ne répond pas',
        'queue-telegram' => 'non vérifié (Redis ne répond pas)',
        'queue-default' => 'non vérifié (Redis ne répond pas)',
        'scheduler' => 'non vérifié (Redis ne répond pas)',
        'Sauvegarde' => 'non vérifié (Redis ne répond pas)',
    ]);
});

it('names Reverb when it answers an error or not at all', function (Closure $answer) {
    $this->reverb = $answer;

    expectHealth(['Reverb' => 'ne répond pas']);
})->with([
    'error' => [fn () => fn () => Http::response('', 500)],
    'no connection' => [fn () => fn () => throw new ConnectionException('zz-secret-4471')],
]);

it('names a service without any heartbeat', function (string $name, string $service) {
    Cache::forget("sav:heartbeat:{$name}");

    expectHealth([$service => 'aucun signe de vie']);
})->with([
    ['telegram-inbound', 'queue-telegram'],
    ['default', 'queue-default'],
    ['scheduler', 'scheduler'],
]);

it('names a service whose heartbeat is stale, after 120 s for a worker and 180 s for the scheduler', function (string $name, string $service, int $limit) {
    $this->travel($limit)->seconds();
    foreach (array_diff(['telegram-inbound', 'default', 'scheduler'], [$name]) as $other) {
        Heartbeat::beat($other);
    }
    expectHealth(code: 0);

    $this->travel(1)->seconds();

    $age = $limit + 1;
    expectHealth([$service => "aucun signe de vie depuis {$age} s"]);
})->with([
    ['telegram-inbound', 'queue-telegram', 120],
    ['default', 'queue-default', 120],
    ['scheduler', 'scheduler', 180],
]);

it('accepts a last backup 25 hours old and names it at 27 hours', function () {
    $healthyServices = function (): void {
        Heartbeat::beat('telegram-inbound', 'default', Heartbeat::SCHEDULER);
    };

    $this->travel(25)->hours();
    $healthyServices();
    expectHealth(code: 0);

    $this->travel(2)->hours();
    $healthyServices();
    expectHealth(['Sauvegarde' => 'dernière réussite le 26/12/2026 à 02:00, il y a plus de 26 h']);
});

it('names a backup that never succeeded, or failed since the last success', function () {
    Heartbeat::forget(Heartbeat::BACKUP);
    expectHealth(['Sauvegarde' => 'aucune réussite']);

    $this->travel(1)->hours();
    Heartbeat::beat(Heartbeat::BACKUP_FAILURE);
    Heartbeat::beat('telegram-inbound', 'default', Heartbeat::SCHEDULER);
    expectHealth(['Sauvegarde' => 'en échec le 26/12/2026 à 03:00, aucune réussite']);

    Heartbeat::beat(Heartbeat::BACKUP);
    $this->travel(1)->minutes();
    Heartbeat::beat(Heartbeat::BACKUP_FAILURE);
    expectHealth(['Sauvegarde' => 'en échec le 26/12/2026 à 03:01, dernière réussite le 26/12/2026 à 03:00']);
});

it('accepts a disk at 80 % and names it at 81 %', function () {
    fakeDisk(80);
    expectHealth(['Disque' => '80 % utilisé'], code: 0);

    fakeDisk(81);
    expectHealth(['Disque' => '81 % utilisé (seuil 80 %)']);

    fakeDisk(null);
    expectHealth(['Disque' => 'non vérifié (dossier des pièces jointes illisible)']);
});

it('reads a real folder for the disk', function () {
    $disk = new DiskUsage;

    expect($disk->percent(storage_path()))->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100)
        ->and($disk->percent(storage_path('absent-4471')))->toBeNull();
});

it('counts a failed job, without printing anything from it', function () {
    failedJob(FetchTelegramAttachment::class);

    expectHealth(['Échecs' => '1 travail(x) en échec, 0 update(s) en échec']);
});

it('counts a failed update once, not again as a failed job', function () {
    config(['queue.default' => 'database']);
    postTelegramUpdate(telegramBotWithSecret(), telegramUpdate('private_text'), 'test-webhook-secret-0123456789')->assertOk();
    failedJob(ProcessUpdate::class);
    TelegramUpdate::query()->update(['status' => UpdateStatus::Failed]);

    expectHealth(['Échecs' => '0 travail(x) en échec, 1 update(s) en échec']);

    // Rejoué avec succès : la ligne restante de `failed_jobs` ne compte pas.
    TelegramUpdate::query()->update(['status' => UpdateStatus::Processed]);
    expectHealth(code: 0);
});

it('writes a heartbeat for each queue of a worker loop and returns nothing', function () {
    $result = Event::until(new Looping('redis', 'first-queue,second-queue'));

    // `false` arrêterait le worker.
    expect($result)->toBeNull()
        ->and(Heartbeat::age('first-queue'))->toBe(0)
        ->and(Heartbeat::age('second-queue'))->toBe(0);
});

it('keeps the worker running when the cache is unreachable', function () {
    Cache::shouldReceive('forever')->andThrow(new RedisException('Connection refused'));

    expect(Event::until(new Looping('redis', 'default')))->toBeNull();
});

it('beats from the loop of a real worker', function () {
    Cache::forget('sav:heartbeat:default');

    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--stop-when-empty' => true]);

    expect(Heartbeat::age('default'))->toBe(0);
});
