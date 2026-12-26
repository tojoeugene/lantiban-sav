<?php

use App\Console\BackupTools;
use App\Console\Commands\RestoreCommand;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Events\MessageSendFailed;
use App\Domain\Messages\Models\Message;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\NullOutput;

// Restauration (E06-REQ-24 à 26, INV-3, Q81). Les bases sont réelles et
// jetables (jamais `sav_test`), les files sont les bases Redis 14 et 15 (jamais
// celles du développement) ; `restic` et `pg_restore` sont simulés.

const DRILL = 'sav_test_drill';

const DRILL_SNAPSHOT = 'a1b2c3d4';

const DRILL_KEY = 'zz-restore-key-4471';

const DRILL_NOISE = 'zz-tool-output-4471';

const DRILL_REDIS = ['default' => 14, 'cache' => 15];

function drillConnection(string $database): string
{
    $name = "drill_{$database}";
    config(["database.connections.{$name}" => [...config('database.connections.pgsql'), 'database' => $database]]);

    return $name;
}

/**
 * Une instruction sur la base de maintenance, hors de toute transaction.
 */
function drillAdmin(string $sql): void
{
    $admin = drillConnection('postgres');
    DB::connection($admin)->unprepared($sql);
    DB::purge($admin);
}

function dropDrillDatabases(): void
{
    foreach ([DRILL, DRILL.'_restore', DRILL.'_before'] as $database) {
        DB::purge(drillConnection($database));
        drillAdmin("drop database if exists {$database} with (force)");
    }
}

/**
 * @return list<string> les bases jetables qui existent
 */
function drillDatabases(): array
{
    $admin = drillConnection('postgres');
    $names = DB::connection($admin)->table('pg_database')
        ->where('datname', 'like', DRILL.'%')->orderBy('datname')->pluck('datname')->all();
    DB::purge($admin);

    return $names;
}

/**
 * Valeur lue dans une base jetable, sur une connexion aussitôt refermée.
 */
function drillValue(string $database, string $sql): mixed
{
    $name = drillConnection($database);
    $value = DB::connection($name)->scalar($sql);
    DB::purge($name);

    return $value;
}

/**
 * Ce que porte une base restaurée : des réponses en attente, tentées ou non, et
 * tout ce qui ne doit pas changer.
 */
function seedRestoredDatabase(string $database): void
{
    $name = drillConnection($database);
    Artisan::call('migrate', ['--database' => $name, '--force' => true], new NullOutput);

    $default = config('database.default');
    config(['database.default' => $name]);

    try {
        $user = User::factory()->create();
        $conversation = outboundConversation();
        $reply = fn () => Message::factory()->outgoing($user)->state(['conversation_id' => $conversation->id]);

        $reply()->pending()->create(['content' => 'jamais tentée']);
        $reply()->pending()->attempted()->create(['content' => 'déjà tentée', 'error_message' => 'ancienne erreur']);
        $reply()->create(['content' => 'envoyée']);
        $reply()->failed(SendFailure::BotBlocked, 'Forbidden')->create(['content' => 'en échec']);
        Message::factory()->internal($user)->create(['conversation_id' => $conversation->id, 'content' => 'note']);
        Message::factory()->incoming()->create(['conversation_id' => $conversation->id, 'content' => 'reçu']);
    } finally {
        config(['database.default' => $default]);
        DB::purge($name);
    }
}

/**
 * @return array<string, array<string, mixed>> les messages d'une base, par texte
 */
function drillMessages(string $database): array
{
    $name = drillConnection($database);
    $rows = DB::connection($name)->table('messages')->orderBy('id')->get();
    DB::purge($name);

    return $rows->keyBy('content')->map(fn (object $row): array => (array) $row)->all();
}

/**
 * Simule les outils ; `pg_restore` remplit vraiment la base qu'il vise.
 *
 * @param  array<string, Closure>  $answers  par nom : `snapshots`, `restore`, `pg_restore`
 * @return ArrayObject<int, array{name: string, command: list<string>, environment: array<string, string>, timeout: int|null}>
 */
function restoreTools(array $answers = []): ArrayObject
{
    $calls = new ArrayObject;

    Process::preventStrayProcesses();
    Process::fake(function (PendingProcess $process) use ($calls, $answers) {
        $command = (array) $process->command;
        $name = $command[0] === 'restic' ? $command[1] : $command[0];

        $calls->append([
            'name' => $name,
            'command' => $command,
            'environment' => $process->environment,
            'timeout' => $process->timeout,
        ]);

        if (isset($answers[$name])) {
            return $answers[$name]($command);
        }

        if ($name === 'snapshots') {
            return Process::result(json_encode([['id' => $command[2]]]));
        }

        if ($name === 'restore' && str_contains($command[2], BackupTools::dumpDirectory())) {
            file_put_contents(BackupTools::dumpFile(), 'dump');
        }

        if ($name === 'pg_restore') {
            seedRestoredDatabase(DRILL.'_restore');
        }

        return Process::result();
    });

    return $calls;
}

/**
 * @param  ArrayObject<int, array{name: string}>  $calls
 * @return list<string>
 */
function restoreCallNames(ArrayObject $calls): array
{
    return array_column($calls->getArrayCopy(), 'name');
}

/**
 * @param  array<string, mixed>  $parameters
 * @return array{int, list<string>, string}
 */
function runRestore(array $parameters = []): array
{
    $logs = captureLogs();
    $output = new BufferedOutput;
    $code = Artisan::call('sav:restore', ['snapshot' => DRILL_SNAPSHOT, ...$parameters], $output);
    $lines = array_values(array_filter(array_map('trim', explode("\n", $output->fetch()))));
    $logged = implode("\n", array_map(
        fn ($log): string => $log->message.' '.json_encode($log->context),
        $logs->getArrayCopy(),
    ));

    return [$code, $lines, $logged];
}

/**
 * Refuse de vider autre chose que les bases Redis des essais.
 */
function assertDrillRedis(): void
{
    foreach (DRILL_REDIS as $connection => $database) {
        if (Redis::connection($connection)->client()->getDbNum() !== $database) {
            throw new RuntimeException('Les files Redis des essais ne sont pas celles attendues.');
        }
    }
}

/**
 * @param  array<string, int>  $databases
 */
function useRedisDatabases(array $databases): void
{
    foreach ($databases as $connection => $database) {
        config(["database.redis.{$connection}.database" => $database]);
    }

    app()->forgetInstance('redis');
    Redis::clearResolvedInstances();
}

/**
 * Des travaux en attente, différés, réservés, des verrous et des signes de vie.
 */
function fillRedis(): void
{
    assertDrillRedis();
    $queue = Redis::connection('default');
    $queue->rpush('queues:telegram-outbound', 'job');
    $queue->zadd('queues:default:delayed', 1, 'job');
    $queue->zadd('queues:default:reserved', 1, 'job');
    $cache = Redis::connection('cache');
    $cache->set('laravel_unique_job:lock', 'owner');
    $cache->set('sav:heartbeat:scheduler', '1');
}

/**
 * @return array{int, int} nombre de clés des deux bases Redis des essais
 */
function redisKeys(): array
{
    return [(int) Redis::connection('default')->dbsize(), (int) Redis::connection('cache')->dbsize()];
}

function occupyLiveDatabase(): void
{
    $name = drillConnection(DRILL);
    DB::connection($name)->unprepared("create table witness (label text); insert into witness values ('ancienne')");
    DB::purge($name);
}

beforeEach(function () {
    $this->freezeTime();
    $this->initialDefault = config('database.default');
    $this->initialRedis = [
        'default' => config('database.redis.default.database'),
        'cache' => config('database.redis.cache.database'),
    ];

    dropDrillDatabases();
    drillAdmin('create database '.DRILL.' template template0');
    useRedisDatabases(DRILL_REDIS);
    assertDrillRedis();
    Redis::connection('default')->flushdb();
    Redis::connection('cache')->flushdb();

    config([
        'database.default' => drillConnection(DRILL),
        'sav.backup' => [
            'repository' => '/backup/depot',
            'password' => DRILL_KEY,
            's3_access_key_id' => '',
            's3_secret_access_key' => '',
        ],
    ]);
});

afterEach(function () {
    config(['database.default' => $this->initialDefault]);

    useRedisDatabases(DRILL_REDIS);
    assertDrillRedis();
    Redis::connection('default')->flushdb();
    Redis::connection('cache')->flushdb();
    useRedisDatabases($this->initialRedis);

    dropDrillDatabases();
    @unlink(BackupTools::dumpFile());
});

it('restores an empty database, marks the pending replies and empties Redis', function () {
    Event::fake([MessageSendFailed::class]);
    fillRedis();
    $calls = restoreTools();

    [$code, $lines, $logged] = runRestore();

    expect($lines)->toBe([
        'Restauration terminée.',
        'Réponses en attente passées en « Envoi incertain » : 2.',
    ])->and($code)->toBe(0)
        ->and(restoreCallNames($calls))->toBe(['snapshots', 'restore', 'restore', 'pg_restore'])
        ->and(array_column($calls->getArrayCopy(), 'command'))->toBe([
            ['restic', 'snapshots', DRILL_SNAPSHOT, '--json'],
            ['restic', 'restore', DRILL_SNAPSHOT.':'.BackupTools::dumpDirectory(), '--target', BackupTools::dumpDirectory()],
            ['restic', 'restore', DRILL_SNAPSHOT.':'.BackupTools::attachmentsDirectory(), '--target', BackupTools::attachmentsDirectory()],
            ['pg_restore', '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges', '--dbname='.DRILL.'_restore', BackupTools::dumpFile()],
        ])
        ->and(array_column($calls->getArrayCopy(), 'timeout'))->toBe([7200, 7200, 7200, 7200])
        ->and($calls[0]['environment'])->toBe(['RESTIC_REPOSITORY' => '/backup/depot', 'RESTIC_PASSWORD' => DRILL_KEY])
        ->and($calls[3]['environment']['PGPASSWORD'])->toBe((string) config('database.connections.pgsql.password'))
        ->and($calls[3]['environment']['PGDATABASE'])->toBe(DRILL.'_restore')
        ->and(redisKeys())->toBe([0, 0])
        ->and(drillDatabases())->toBe([DRILL])
        ->and(is_file(BackupTools::dumpFile()))->toBeFalse();

    $messages = drillMessages(DRILL);

    foreach (['jamais tentée', 'déjà tentée'] as $content) {
        expect($messages[$content]['send_status'])->toBe('failed')
            ->and($messages[$content]['send_failure'])->toBe('uncertain')
            ->and($messages[$content]['error_message'])->toBeNull();
    }

    expect($messages['envoyée']['send_status'])->toBe('sent')
        ->and($messages['en échec']['send_failure'])->toBe('bot_blocked')
        ->and($messages['en échec']['error_message'])->toBe('Forbidden')
        ->and($messages['note']['send_status'])->toBeNull()
        ->and($messages['reçu']['send_status'])->toBeNull()
        // `updated_at` ne bouge pas : deux restaurations donnent la même base.
        ->and($messages['jamais tentée']['updated_at'])->toBe($messages['envoyée']['updated_at'])
        ->and(drillValue(DRILL, 'select count(*) from notifications'))->toBe(0);
    Event::assertNotDispatched(MessageSendFailed::class);

    expect(implode(' ', array_merge(...array_column($calls->getArrayCopy(), 'command'))).implode("\n", $lines).$logged)
        ->not->toContain(DRILL_KEY)
        ->not->toContain('jamais tentée');
});

it('refuses an occupied database without --overwrite and touches nothing', function () {
    occupyLiveDatabase();
    fillRedis();
    $calls = restoreTools();
    // L'export d'une sauvegarde en cours : un refus n'y touche pas.
    File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);
    file_put_contents(BackupTools::dumpFile(), 'export en cours');

    [$code, $lines] = runRestore();

    expect(file_get_contents(BackupTools::dumpFile()))->toBe('export en cours')
        ->and($code)->toBe(1)
        ->and($lines)->toBe(['La base contient déjà des données. Relancez avec --overwrite pour la remplacer.'])
        ->and(restoreCallNames($calls))->toBe(['snapshots'])
        ->and(redisKeys())->toBe([3, 2])
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillValue(DRILL, 'select label from witness'))->toBe('ancienne');
});

it('replaces an occupied database with --overwrite, and gives the same data a second time', function () {
    occupyLiveDatabase();
    restoreTools();

    [$code] = runRestore(['--overwrite' => true]);

    expect($code)->toBe(0)
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillValue(DRILL, "select count(*) from pg_tables where tablename = 'witness'"))->toBe(0);

    $columns = ['content', 'direction', 'send_status', 'send_failure', 'error_message'];
    $data = fn (): array => array_map(
        fn (array $row): array => array_intersect_key($row, array_flip($columns)),
        drillMessages(DRILL),
    );
    $first = $data();

    [$code, $lines] = runRestore(['--overwrite' => true]);

    expect($code)->toBe(0)
        ->and($lines[1])->toBe('Réponses en attente passées en « Envoi incertain » : 2.')
        ->and($data())->toBe($first)
        ->and(drillDatabases())->toBe([DRILL]);
});

it('asks to stop the services while another connection uses the database', function () {
    occupyLiveDatabase();
    fillRedis();
    $calls = restoreTools();
    $service = drillConnection(DRILL.'_service');
    config(["database.connections.{$service}.database" => DRILL]);
    DB::connection($service)->select('select 1');

    try {
        [$code, $lines] = runRestore(['--overwrite' => true]);

        expect($code)->toBe(1)
            ->and($lines)->toBe(["Arrêtez d'abord les services : la base est utilisée."])
            ->and(restoreCallNames($calls))->toBe(['snapshots'])
            ->and(redisKeys())->toBe([3, 2])
            ->and(drillDatabases())->toBe([DRILL])
            ->and(DB::connection($service)->scalar('select label from witness'))->toBe('ancienne');
    } finally {
        DB::purge($service);
    }
});

it('keeps its own connections on their database after a reconnection, never the live one', function () {
    $reached = [];
    restoreTools(['pg_restore' => function () use (&$reached) {
        seedRestoredDatabase(DRILL.'_restore');

        foreach (['sav_side', 'sav_maintenance'] as $name) {
            // Une connexion perdue : la requête suivante la rouvre.
            DB::connection($name)->disconnect();
            $reached[$name] = DB::connection($name)->scalar('select current_database()');
        }

        return Process::result();
    }]);

    [$code] = runRestore();

    expect($reached)->toBe(['sav_side' => DRILL.'_restore', 'sav_maintenance' => 'postgres'])
        ->and($code)->toBe(0);
});

it('lets only one restore run at a time, before any change', function () {
    occupyLiveDatabase();
    fillRedis();
    // Ce que la restauration en cours a préparé : la base à côté et l'export.
    drillAdmin('create database '.DRILL.'_restore template template0');
    File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);
    file_put_contents(BackupTools::dumpFile(), 'export en cours');
    $calls = restoreTools();
    $other = drillConnection('postgres');
    DB::connection($other)->scalar('select pg_try_advisory_lock(?)', [RestoreCommand::LOCK]);

    try {
        [$code, $lines] = runRestore(['--overwrite' => true]);
    } finally {
        DB::purge($other);
    }

    expect($code)->toBe(1)
        ->and($lines)->toBe(['Une restauration est déjà en cours.'])
        ->and(restoreCallNames($calls))->toBe(['snapshots'])
        ->and(file_get_contents(BackupTools::dumpFile()))->toBe('export en cours')
        ->and(redisKeys())->toBe([3, 2])
        ->and(drillDatabases())->toBe([DRILL, DRILL.'_restore'])
        ->and(drillValue(DRILL, 'select label from witness'))->toBe('ancienne');
});

it('drops what an interrupted restore left over', function () {
    drillAdmin('create database '.DRILL.'_restore template template0');
    drillAdmin('create database '.DRILL.'_before template template0');
    restoreTools();

    [$code] = runRestore();

    expect($code)->toBe(0)
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillMessages(DRILL))->toHaveCount(6);
});

it('keeps the live database when the swap fails halfway: both renames or none', function () {
    occupyLiveDatabase();
    $holder = null;
    restoreTools(['pg_restore' => function () use (&$holder) {
        seedRestoredDatabase(DRILL.'_restore');
        // Une connexion reste sur la base préparée : le second renommage échoue.
        $holder = drillConnection(DRILL.'_restore');
        DB::connection($holder)->select('select 1');

        return Process::result();
    }]);

    try {
        [$code, $lines] = runRestore(['--overwrite' => true]);
    } finally {
        DB::purge($holder);
    }

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Restauration en échec à l'étape « échange des bases » (erreur inattendue). La base en service n'a pas été modifiée."])
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillValue(DRILL, 'select label from witness'))->toBe('ancienne');
});

it('stops before the swap when Redis does not answer', function () {
    occupyLiveDatabase();
    restoreTools();
    config(['database.redis.default.port' => 1]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstances();

    try {
        [$code, $lines] = runRestore(['--overwrite' => true]);
    } finally {
        config(['database.redis.default.port' => config('database.redis.cache.port')]);
    }

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Restauration en échec à l'étape « files Redis » (erreur inattendue). La base en service n'a pas été modifiée."])
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillValue(DRILL, 'select label from witness'))->toBe('ancienne');
});

it('refuses a malformed identifier before running anything', function (string $snapshot) {
    $calls = restoreTools();

    [$code, $lines] = runRestore(['snapshot' => $snapshot]);

    expect($code)->toBe(1)
        ->and($lines)->toBe(['Identifiant de sauvegarde invalide.'])
        ->and($calls)->toHaveCount(0);
})->with(['latest', '--help', 'A1B2C3D4', 'a1b2c3d', "a1b2c3d4\n", 'a1b2c3d4:/etc']);

it('refuses an unknown snapshot before any change', function (Closure $answer, string $sentence) {
    fillRedis();
    $calls = restoreTools(['snapshots' => $answer]);

    [$code, $lines] = runRestore();

    expect($code)->toBe(1)
        ->and($lines)->toBe([$sentence])
        ->and(restoreCallNames($calls))->toBe(['snapshots'])
        ->and(redisKeys())->toBe([3, 2])
        ->and(drillDatabases())->toBe([DRILL]);
})->with([
    'error' => [fn () => Process::result('', 'no matching ID found for prefix "a1b2c3d4"', 1), 'Sauvegarde introuvable.'],
    'empty list' => [fn () => Process::result('[]'), 'Sauvegarde introuvable.'],
    'warning only' => [fn () => Process::result(''), 'Sauvegarde introuvable.'],
    'wrong key' => [fn () => Process::result('', DRILL_NOISE, 12), 'La clé de chiffrement est fausse.'],
    'unreachable' => [fn () => Process::result('', DRILL_NOISE, 1), "Restauration en échec à l'étape « recherche de la sauvegarde » (code 1). La base en service n'a pas été modifiée."],
]);

it('names the step and the code of a failure, and keeps the live database', function (string $tool, string $step, array $ran) {
    occupyLiveDatabase();
    fillRedis();
    $calls = restoreTools([$tool => fn () => Process::result('', DRILL_NOISE, 1)]);

    [$code, $lines, $logged] = runRestore(['--overwrite' => true]);

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Restauration en échec à l'étape « {$step} » (code 1). La base en service n'a pas été modifiée."])
        ->and($logged)->not->toContain(DRILL_NOISE)
        ->and(restoreCallNames($calls))->toBe($ran)
        ->and(redisKeys())->toBe([3, 2])
        ->and(drillDatabases())->toBe([DRILL])
        ->and(drillValue(DRILL, 'select label from witness'))->toBe('ancienne');
})->with([
    'files' => ['restore', 'export de la base', ['snapshots', 'restore']],
    'database' => ['pg_restore', 'restauration de la base', ['snapshots', 'restore', 'restore', 'pg_restore']],
]);

it('names the empty settings and runs nothing', function () {
    config(['sav.backup.password' => '']);
    $calls = restoreTools();

    [$code, $lines] = runRestore();

    expect($code)->toBe(1)
        ->and($lines)->toBe(['Restauration impossible, réglages vides : RESTIC_PASSWORD.'])
        ->and($calls)->toHaveCount(0);
});
