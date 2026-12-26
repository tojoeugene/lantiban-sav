<?php

namespace App\Console;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Ce que `sav:backup` et `sav:restore` partagent (Q81) : les réglages, les
 * dossiers et les appels à `restic` et aux outils PostgreSQL. Les mots de passe
 * ne passent que par l'environnement, jamais en argument (INV-4).
 */
class BackupTools
{
    /** Hôte inscrit dans les instantanés : celui du conteneur change à chaque fois. */
    public const HOST = 'lantiban-sav';

    /** Délai d'un outil, en secondes ; Laravel en donne 60 par défaut. */
    public const TIMEOUT = 7200;

    /** Code de `restic` pour une clé de chiffrement fausse. */
    private const WRONG_KEY_CODE = 12;

    /**
     * @return list<string> noms des variables obligatoires restées vides
     */
    public static function missingSettings(): array
    {
        return array_keys(array_filter([
            'RESTIC_REPOSITORY' => (string) config('sav.backup.repository') === '',
            'RESTIC_PASSWORD' => (string) config('sav.backup.password') === '',
        ]));
    }

    /**
     * Dossier où la base est exportée, puis restaurée.
     */
    public static function dumpDirectory(): string
    {
        return storage_path('app/backup');
    }

    public static function dumpFile(): string
    {
        return self::dumpDirectory().'/database.dump';
    }

    public static function attachmentsDirectory(): string
    {
        return (string) config('filesystems.disks.attachments.root');
    }

    /**
     * @param  list<string>  $arguments
     *
     * @throws ToolFailed
     */
    public static function restic(string $step, array $arguments, int $timeout = self::TIMEOUT): ProcessResult
    {
        return self::run($step, ['restic', ...$arguments], array_filter([
            'RESTIC_REPOSITORY' => (string) config('sav.backup.repository'),
            'RESTIC_PASSWORD' => (string) config('sav.backup.password'),
            'AWS_ACCESS_KEY_ID' => (string) config('sav.backup.s3_access_key_id'),
            'AWS_SECRET_ACCESS_KEY' => (string) config('sav.backup.s3_secret_access_key'),
        ], fn (string $value): bool => $value !== ''), $timeout, restic: true);
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, mixed>  $connection  réglages de la base visée
     *
     * @throws ToolFailed
     */
    public static function postgres(string $step, array $command, array $connection): ProcessResult
    {
        return self::run($step, $command, [
            'PGHOST' => (string) $connection['host'],
            'PGPORT' => (string) $connection['port'],
            'PGUSER' => (string) $connection['username'],
            'PGPASSWORD' => (string) $connection['password'],
            'PGDATABASE' => (string) $connection['database'],
        ], self::TIMEOUT);
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     */
    private static function run(string $step, array $command, array $environment, int $timeout, bool $restic = false): ProcessResult
    {
        try {
            $result = Process::timeout($timeout)->env($environment)->run($command);
        } catch (ProcessTimedOutException) {
            throw new ToolFailed($step, null);
        }

        if ($result->failed()) {
            throw new ToolFailed(
                $step,
                $result->exitCode(),
                $restic && $result->exitCode() === self::WRONG_KEY_CODE,
                $result->output(),
                $result->errorOutput(),
            );
        }

        return $result;
    }
}
