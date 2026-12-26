<?php

use App\Console\BackupTools;
use App\Console\Commands\BackupCommand;
use App\Console\Heartbeat;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOut;
use Symfony\Component\Process\Process as SymfonyProcess;

// Sauvegarde (E06-REQ-20 à 23, Q81). `restic` et `pg_dump` sont simulés : ni
// l'image de développement ni la CI ne les ont.

const BACKUP_KEY = 'zz-backup-key-4471';

const BACKUP_S3_SECRET = 'zz-s3-secret-4471';

const BACKUP_TOOL_NOISE = 'zz-tool-output-4471';

const BACKUP_SNAPSHOT = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

/**
 * Simule les outils. Chaque appel est noté sous son nom (`cat`, `unlock`,
 * `pg_dump`, `backup`, `forget`, `prune`) ; `$answers` remplace la réponse de
 * certains. `pg_dump` écrit son fichier, comme le vrai.
 *
 * @param  array<string, Closure>  $answers
 * @return ArrayObject<int, array{name: string, command: list<string>, environment: array<string, string>, timeout: int|null, dump: bool}>
 */
function backupTools(array $answers = []): ArrayObject
{
    $calls = new ArrayObject;

    Process::preventStrayProcesses();
    Process::fake(function (PendingProcess $process) use ($calls, $answers) {
        $command = (array) $process->command;
        $name = match (true) {
            $command[0] !== 'restic' => $command[0],
            $command[1] === 'forget' && in_array('--prune', $command, true) => 'prune',
            default => $command[1],
        };

        $calls->append([
            'name' => $name,
            'command' => $command,
            'environment' => $process->environment,
            'timeout' => $process->timeout,
            'dump' => is_file(BackupTools::dumpFile()),
        ]);

        if ($name === 'pg_dump') {
            file_put_contents(BackupTools::dumpFile(), 'dump');
        }

        return isset($answers[$name]) ? $answers[$name]() : Process::result();
    });

    return $calls;
}

/**
 * @param  ArrayObject<int, array{name: string}>  $calls
 * @return list<string>
 */
function backupCallNames(ArrayObject $calls): array
{
    return array_column($calls->getArrayCopy(), 'name');
}

function backupFailsWith(int $code, string $output = ''): Closure
{
    return fn () => Process::result($output, BACKUP_TOOL_NOISE, $code);
}

function backupTimesOut(): Closure
{
    return fn () => throw new ProcessTimedOutException(
        new SymfonyTimedOut(new SymfonyProcess(['restic']), SymfonyTimedOut::TYPE_GENERAL),
        Process::result(),
    );
}

/**
 * Lance la commande ; rend son code, ses phrases et ce qu'elle a journalisé.
 *
 * @return array{int, list<string>, string}
 */
function runBackup(): array
{
    $logs = captureLogs();
    $code = Artisan::call('sav:backup');
    $lines = array_values(array_filter(array_map('trim', explode("\n", Artisan::output()))));
    $logged = implode("\n", array_map(
        fn ($log): string => $log->message.' '.json_encode($log->context),
        $logs->getArrayCopy(),
    ));

    return [$code, $lines, $logged];
}

beforeEach(function () {
    $this->freezeTime();
    config(['sav.backup' => [
        'repository' => 's3:https://storage.test/bucket',
        'password' => BACKUP_KEY,
        's3_access_key_id' => 'zz-access-id',
        's3_secret_access_key' => BACKUP_S3_SECRET,
    ]]);
});

afterEach(function () {
    @unlink(BackupTools::dumpFile());
});

it('dumps the database, sends both parts as one snapshot, then prunes', function () {
    $calls = backupTools();

    [$code, $lines, $logged] = runBackup();

    expect($code)->toBe(0)
        ->and($lines)->toBe(['Sauvegarde faite.'])
        ->and(backupCallNames($calls))->toBe(['cat', 'unlock', 'pg_dump', 'backup', 'prune'])
        ->and(array_column($calls->getArrayCopy(), 'command'))->toBe([
            ['restic', 'cat', 'config', '--no-lock'],
            ['restic', 'unlock'],
            ['pg_dump', '--format=custom', '--compress=none', '--file='.BackupTools::dumpFile()],
            ['restic', 'backup', '--host', 'lantiban-sav', '--json', '--quiet', BackupTools::dumpDirectory(), BackupTools::attachmentsDirectory()],
            ['restic', 'forget', '--host', 'lantiban-sav', '--group-by', 'host', '--keep-daily', '7', '--keep-weekly', '4', '--keep-monthly', '3', '--prune'],
        ])
        ->and(array_column($calls->getArrayCopy(), 'timeout'))->toBe([60, 7200, 7200, 7200, 7200])
        // Le fichier de la base est là pendant l'envoi, plus après.
        ->and($calls[3]['dump'])->toBeTrue()
        ->and(is_file(BackupTools::dumpFile()))->toBeFalse()
        ->and(Heartbeat::age(Heartbeat::BACKUP))->toBe(0)
        ->and(Heartbeat::at(Heartbeat::BACKUP_FAILURE))->toBeNull();

    // Les secrets passent par l'environnement, jamais par les arguments.
    $connection = config('database.connections.pgsql');

    expect($calls[0]['environment'])->toBe([
        'RESTIC_REPOSITORY' => 's3:https://storage.test/bucket',
        'RESTIC_PASSWORD' => BACKUP_KEY,
        'AWS_ACCESS_KEY_ID' => 'zz-access-id',
        'AWS_SECRET_ACCESS_KEY' => BACKUP_S3_SECRET,
    ])->and($calls[2]['environment'])->toBe([
        'PGHOST' => (string) $connection['host'],
        'PGPORT' => (string) $connection['port'],
        'PGUSER' => (string) $connection['username'],
        'PGPASSWORD' => (string) $connection['password'],
        // `sav_test`, ou sa copie quand les tests tournent en parallèle.
        'PGDATABASE' => DB::connection()->getDatabaseName(),
    ]);

    $arguments = implode(' ', array_merge(...array_column($calls->getArrayCopy(), 'command')));

    expect($arguments.implode("\n", $lines).$logged)
        ->not->toContain(BACKUP_KEY)
        ->not->toContain(BACKUP_S3_SECRET)
        ->not->toContain('storage.test');
});

it('sends no empty S3 key to restic', function () {
    config(['sav.backup.s3_access_key_id' => '', 'sav.backup.s3_secret_access_key' => '']);
    $calls = backupTools();

    runBackup();

    expect(array_keys($calls[0]['environment']))->toBe(['RESTIC_REPOSITORY', 'RESTIC_PASSWORD']);
});

it('names the empty settings without any value, and runs nothing', function (array $empty, string $names) {
    config(array_fill_keys($empty, ''));
    $calls = backupTools();

    [$code, $lines, $logged] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Sauvegarde impossible, réglages vides : {$names}."])
        ->and($calls)->toHaveCount(0)
        ->and($logged)->not->toContain(BACKUP_KEY)
        ->and(Heartbeat::age(Heartbeat::BACKUP_FAILURE))->toBe(0);
})->with([
    'repository' => [['sav.backup.repository'], 'RESTIC_REPOSITORY'],
    'key' => [['sav.backup.password'], 'RESTIC_PASSWORD'],
    'both' => [['sav.backup.repository', 'sav.backup.password'], 'RESTIC_REPOSITORY, RESTIC_PASSWORD'],
]);

it('lets only one backup run at a time', function () {
    $calls = backupTools();
    config(['database.connections.other' => config('database.connections.pgsql')]);
    DB::connection('other')->scalar('select pg_try_advisory_lock(?)', [BackupCommand::LOCK]);
    // L'export de la sauvegarde en cours : la seconde n'y touche pas.
    File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);
    file_put_contents(BackupTools::dumpFile(), 'export en cours');

    try {
        [$code, $lines] = runBackup();

        expect(file_get_contents(BackupTools::dumpFile()))->toBe('export en cours')
            ->and($code)->toBe(1)
            ->and($lines)->toBe(['Une sauvegarde est déjà en cours.'])
            ->and($calls)->toHaveCount(0)
            ->and(Heartbeat::at(Heartbeat::BACKUP_FAILURE))->toBeNull();
    } finally {
        DB::purge('other');
    }

    // La première terminée, la suivante passe, et elle rend le verrou.
    expect(runBackup()[0])->toBe(0)
        ->and(DB::connection('other')->scalar('select pg_try_advisory_lock(?)', [BackupCommand::LOCK]))->toBeTrue();

    DB::purge('other');
});

it('removes the dump left by a killed run, even when it stops before the export', function () {
    File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);
    file_put_contents(BackupTools::dumpFile(), 'export abandonné');
    $calls = backupTools(['cat' => backupFailsWith(10)]);

    [$code] = runBackup();

    expect($code)->toBe(1)
        ->and(backupCallNames($calls))->toBe(['cat'])
        ->and($calls[0]['dump'])->toBeFalse()
        ->and(is_file(BackupTools::dumpFile()))->toBeFalse();
});

it('says that the encryption key is wrong, and writes nothing', function () {
    $calls = backupTools(['cat' => backupFailsWith(12)]);

    [$code, $lines] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe(['La clé de chiffrement est fausse.'])
        ->and(backupCallNames($calls))->toBe(['cat'])
        ->and(Heartbeat::age(Heartbeat::BACKUP_FAILURE))->toBe(0);
});

it('names the step and the code of a failure, and prunes nothing', function (string $tool, Closure $answer, string $step, string $cause, array $ran) {
    $calls = backupTools([$tool => $answer]);

    [$code, $lines, $logged] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Sauvegarde en échec à l'étape « {$step} » ({$cause})."])
        ->and(backupCallNames($calls))->toBe($ran)
        ->and($logged)->toContain("« {$step} »")
        ->not->toContain(BACKUP_TOOL_NOISE)
        ->not->toContain(BACKUP_KEY)
        ->and(is_file(BackupTools::dumpFile()))->toBeFalse()
        ->and(Heartbeat::at(Heartbeat::BACKUP))->toBeNull()
        ->and(Heartbeat::age(Heartbeat::BACKUP_FAILURE))->toBe(0);
})->with([
    'repository absent' => ['cat', backupFailsWith(10), 'dépôt', 'code 10', ['cat']],
    'repository locked' => ['cat', backupFailsWith(11), 'dépôt', 'code 11', ['cat']],
    'destination unreachable' => ['cat', backupTimesOut(), 'dépôt', 'délai dépassé', ['cat']],
    'unlock' => ['unlock', backupFailsWith(1), 'verrous', 'code 1', ['cat', 'unlock']],
    'database' => ['pg_dump', backupFailsWith(1), 'export de la base', 'code 1', ['cat', 'unlock', 'pg_dump']],
    'dump timeout' => ['pg_dump', backupTimesOut(), 'export de la base', 'délai dépassé', ['cat', 'unlock', 'pg_dump']],
    'files or destination' => ['backup', backupFailsWith(1), 'envoi', 'code 1', ['cat', 'unlock', 'pg_dump', 'backup']],
    'send timeout' => ['backup', backupTimesOut(), 'envoi', 'délai dépassé', ['cat', 'unlock', 'pg_dump', 'backup']],
]);

it('records a failure when the database does not answer', function () {
    $calls = backupTools();
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        [$code, $lines, $logged] = runBackup();
    } finally {
        config(['database.default' => $default]);
    }

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Sauvegarde en échec à l'étape « base de données » (erreur inattendue)."])
        ->and($logged)->not->toContain('SQLSTATE')
        ->and($calls)->toHaveCount(0)
        ->and(Heartbeat::age(Heartbeat::BACKUP_FAILURE))->toBe(0);
});

it('forgets the incomplete snapshot alone when some files were not read', function () {
    $summary = '{"message_type":"summary","files_new":1,"snapshot_id":"'.BACKUP_SNAPSHOT.'"}'."\n";
    $calls = backupTools(['backup' => backupFailsWith(3, $summary)]);

    [$code, $lines] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe(["Sauvegarde en échec à l'étape « envoi » (code 3)."])
        ->and(backupCallNames($calls))->toBe(['cat', 'unlock', 'pg_dump', 'backup', 'forget'])
        ->and($calls[4]['command'])->toBe(['restic', 'forget', BACKUP_SNAPSHOT])
        ->and(Heartbeat::at(Heartbeat::BACKUP))->toBeNull()
        ->and(Heartbeat::age(Heartbeat::BACKUP_FAILURE))->toBe(0);
});

it('says when the incomplete snapshot stays', function (string $output, Closure $forget, string $sentence) {
    backupTools(['backup' => backupFailsWith(3, $output), 'forget' => $forget]);

    [$code, $lines] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe([$sentence, "Sauvegarde en échec à l'étape « envoi » (code 3)."]);
})->with([
    'no identifier' => ['', fn () => Process::result(), "L'instantané incomplet n'a pas été identifié."],
    'forget fails' => ['{"message_type":"summary","snapshot_id":"'.BACKUP_SNAPSHOT.'"}', backupFailsWith(11), "L'instantané incomplet n'a pas pu être supprimé (code 11)."],
]);

it('counts a backup whose cleaning fails as a success', function () {
    Heartbeat::beat(Heartbeat::BACKUP_FAILURE);
    backupTools(['prune' => backupFailsWith(11)]);

    [$code, $lines, $logged] = runBackup();

    expect($code)->toBe(1)
        ->and($lines)->toBe(['Sauvegarde faite, nettoyage en échec.'])
        ->and($logged)->toContain('"code":11')->not->toContain(BACKUP_TOOL_NOISE)
        ->and(Heartbeat::age(Heartbeat::BACKUP))->toBe(0)
        ->and(Heartbeat::at(Heartbeat::BACKUP_FAILURE))->toBeNull();
});

it('is scheduled at 02:00 in Madagascar, which is 23:00 UTC, and then backs up', function () {
    app(Kernel::class)->bootstrap();
    $event = collect(app(Schedule::class)->events())
        ->sole(fn (ScheduledEvent $event): bool => $event->description === 'sav:backup');

    $this->travelTo('2026-12-26 23:00:00 UTC');
    expect($event->isDue(app()))->toBeTrue();

    foreach (['2026-12-26 02:00:00 UTC', '2026-12-26 22:59:00 UTC', '2026-12-26 23:01:00 UTC'] as $other) {
        $this->travelTo($other);
        expect($event->isDue(app()))->toBeFalse();
    }

    $calls = backupTools();
    $event->run(app());

    expect(backupCallNames($calls))->toBe(['cat', 'unlock', 'pg_dump', 'backup', 'prune']);
});
