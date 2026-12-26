<?php

namespace App\Console\Commands;

use App\Console\BackupTools;
use App\Console\Heartbeat;
use App\Console\ToolFailed;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sauvegarde chiffrée de la base et des pièces jointes en un seul instantané
 * `restic`, puis nettoyage (Q81). N'affiche et ne journalise que des phrases
 * fixes, le nom d'une étape et un code, jamais la sortie d'un outil (INV-4).
 */
class BackupCommand extends Command
{
    /** Verrou consultatif de PostgreSQL : libéré même si le processus meurt. */
    public const LOCK = 1_396_790_850;

    /** Attente maximale pour prouver la destination et la clé, en secondes. */
    private const PROBE_TIMEOUT = 60;

    private const CONNECTION = 'sav_backup';

    /**
     * @var string
     */
    protected $signature = 'sav:backup';

    /**
     * @var string
     */
    protected $description = 'Sauvegarde chiffrée de la base et des pièces jointes, puis nettoyage';

    private string $step = 'base de données';

    public function handle(): int
    {
        $this->step = 'base de données';

        $missing = BackupTools::missingSettings();

        if ($missing !== []) {
            return $this->failBackup('Sauvegarde impossible, réglages vides : '.implode(', ', $missing).'.');
        }

        // Connexion à part : elle ne sert qu'à tenir le verrou.
        config(['database.connections.'.self::CONNECTION => (array) config('database.connections.'.config('database.default'))]);

        try {
            $connection = DB::connection(self::CONNECTION);

            if (! $connection->scalar('select pg_try_advisory_lock(?)', [self::LOCK])) {
                // La première sauvegarde continue : ce n'est pas un échec de sauvegarde.
                return $this->say('Une sauvegarde est déjà en cours.', self::FAILURE);
            }

            // Un passage tué laisse l'export en clair, même si celui-ci s'arrête avant d'en écrire un.
            File::delete(BackupTools::dumpFile());

            return $this->backup($connection);
        } catch (ToolFailed $failure) {
            return $this->failBackup(
                $failure->wrongKey
                    ? 'La clé de chiffrement est fausse.'
                    : "Sauvegarde en échec à l'étape « {$failure->step} » ({$failure->cause()}).",
            );
        } catch (Throwable $exception) {
            return $this->failBackup(
                "Sauvegarde en échec à l'étape « {$this->step} » (erreur inattendue).",
                ['exception' => $exception::class],
            );
        } finally {
            DB::purge(self::CONNECTION);
        }
    }

    private function backup(Connection $connection): int
    {
        // La destination et la clé sont prouvées avant l'export de la base. Sans
        // verrou : un verrou abandonné arrêterait le passage avant `unlock`.
        $this->step = 'dépôt';
        BackupTools::restic($this->step, ['cat', 'config', '--no-lock'], self::PROBE_TIMEOUT);

        // Ne retire que les verrous abandonnés : un nettoyage tué bloquerait la suite.
        $this->step = 'verrous';
        BackupTools::restic($this->step, ['unlock']);

        $file = BackupTools::dumpFile();

        try {
            $this->step = 'export de la base';
            File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);
            // La base avant les fichiers : aucun n'est jamais supprimé, tout
            // fichier qu'elle nomme est donc sur le disque quand il est lu.
            // Sans compression : `restic` compresse et dédoublonne.
            BackupTools::postgres($this->step, ['pg_dump', '--format=custom', '--compress=none', '--file='.$file], $connection->getConfig());

            $this->step = 'envoi';
            $this->send();
        } finally {
            File::delete($file);
        }

        Heartbeat::beat(Heartbeat::BACKUP);
        Heartbeat::forget(Heartbeat::BACKUP_FAILURE);

        return $this->prune();
    }

    /**
     * La base et les pièces jointes dans un seul instantané.
     */
    private function send(): void
    {
        try {
            BackupTools::restic($this->step, [
                'backup', '--host', BackupTools::HOST, '--json', '--quiet',
                BackupTools::dumpDirectory(), BackupTools::attachmentsDirectory(),
            ]);
        } catch (ToolFailed $failure) {
            // Code 3 : des fichiers n'ont pas été lus, `restic` a tout de même
            // écrit un instantané, incomplet.
            if ($failure->exitCode === 3) {
                $this->forgetIncomplete($failure->output);
            }

            throw $failure;
        }
    }

    private function forgetIncomplete(string $output): void
    {
        if (preg_match('/"snapshot_id":"([0-9a-f]{8,64})"/', $output, $matches) !== 1) {
            $this->say("L'instantané incomplet n'a pas été identifié.", self::FAILURE);

            return;
        }

        try {
            BackupTools::restic('envoi', ['forget', $matches[1]]);
        } catch (ToolFailed $failure) {
            $this->say("L'instantané incomplet n'a pas pu être supprimé ({$failure->cause()}).", self::FAILURE);
        }
    }

    /**
     * Les jours sont ceux de `TZ` (Madagascar en production).
     */
    private function prune(): int
    {
        try {
            BackupTools::restic('nettoyage', [
                'forget', '--host', BackupTools::HOST, '--group-by', 'host',
                '--keep-daily', '7', '--keep-weekly', '4', '--keep-monthly', '3', '--prune',
            ]);
        } catch (ToolFailed $failure) {
            return $this->say('Sauvegarde faite, nettoyage en échec.', self::FAILURE, [
                'step' => $failure->step,
                'code' => $failure->exitCode,
            ]);
        }

        return $this->say('Sauvegarde faite.', self::SUCCESS);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failBackup(string $sentence, array $context = []): int
    {
        Heartbeat::beat(Heartbeat::BACKUP_FAILURE);

        return $this->say($sentence, self::FAILURE, $context);
    }

    /**
     * Affiche et journalise : la sortie du scheduler est perdue, pas son journal.
     *
     * @param  array<string, mixed>  $context
     */
    private function say(string $sentence, int $code, array $context = []): int
    {
        $this->line($sentence);
        Log::log($code === self::SUCCESS ? 'info' : 'error', $sentence, $context);

        return $code;
    }
}
