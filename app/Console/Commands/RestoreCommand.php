<?php

namespace App\Console\Commands;

use App\Console\BackupTools;
use App\Console\ToolFailed;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Restauration d'un instantané (Q81). La base est préparée à côté, ses réponses
 * en attente y passent « Envoi incertain », puis elle prend la place de la base
 * en service : à aucun moment celle-ci ne porte une réponse restaurée encore en
 * attente, et rien ne repart seul vers Telegram (INV-3). N'affiche et ne
 * journalise que des phrases fixes, le nom d'une étape et un code (INV-4).
 */
class RestoreCommand extends Command
{
    /** Verrou consultatif de PostgreSQL : libéré même si le processus meurt. */
    public const LOCK = 1_396_790_851;

    /** Base où PostgreSQL permet de créer, renommer et supprimer les autres. */
    private const MAINTENANCE = 'sav_maintenance';

    private const SIDE = 'sav_side';

    /**
     * @var string
     */
    protected $signature = 'sav:restore
        {snapshot : Identifiant de la sauvegarde (restic snapshots)}
        {--overwrite : Remplace une base qui contient des données}';

    /**
     * @var string
     */
    protected $description = 'Restaure une sauvegarde : base et pièces jointes, réponses en attente en « Envoi incertain »';

    private string $step = 'recherche de la sauvegarde';

    public function handle(): int
    {
        $this->step = 'recherche de la sauvegarde';

        $missing = BackupTools::missingSettings();

        if ($missing !== []) {
            return $this->refuse('Restauration impossible, réglages vides : '.implode(', ', $missing).'.');
        }

        $snapshot = (string) $this->argument('snapshot');

        // Un identifiant seulement : jamais une option de `restic`.
        if (preg_match('/\A[0-9a-f]{8,64}\z/', $snapshot) !== 1) {
            return $this->refuse('Identifiant de sauvegarde invalide.');
        }

        try {
            return $this->restore($snapshot);
        } catch (ToolFailed $failure) {
            return $this->refuse(match (true) {
                $failure->wrongKey => 'La clé de chiffrement est fausse.',
                str_contains($failure->errorOutput, 'no matching ID found') => 'Sauvegarde introuvable.',
                default => "Restauration en échec à l'étape « {$failure->step} » ({$failure->cause()}). La base en service n'a pas été modifiée.",
            });
        } catch (Throwable $exception) {
            return $this->refuse(
                "Restauration en échec à l'étape « {$this->step} » (erreur inattendue). La base en service n'a pas été modifiée.",
                ['exception' => $exception::class],
            );
        } finally {
            DB::purge(self::SIDE);
            DB::purge(self::MAINTENANCE);
        }
    }

    private function restore(string $snapshot): int
    {
        // Un identifiant inconnu peut ne donner qu'un avertissement et une liste vide.
        $found = json_decode(BackupTools::restic($this->step, ['snapshots', $snapshot, '--json'])->output(), true);

        if (! is_array($found) || count($found) !== 1) {
            return $this->refuse('Sauvegarde introuvable.');
        }

        $this->step = 'base de données';
        $live = DB::connection()->getConfig();

        // Deux restaurations à la fois se supprimeraient la base préparée.
        $maintenance = $this->connectionTo(self::MAINTENANCE, $live, 'postgres');

        if (! $maintenance->scalar('select pg_try_advisory_lock(?)', [self::LOCK])) {
            return $this->refuse('Une restauration est déjà en cours.');
        }

        $refusal = $this->refusal(DB::connection());
        DB::purge();

        if ($refusal !== null) {
            return $this->refuse($refusal);
        }

        // L'export n'est effacé que par qui l'a restauré : avant les refus, celui
        // d'une sauvegarde en cours serait perdu.
        try {
            $this->restoreFiles($snapshot);
            $pending = $this->replaceDatabase($live);
        } finally {
            File::delete(BackupTools::dumpFile());
        }

        $this->say('Restauration terminée.', self::SUCCESS);

        return $this->say("Réponses en attente passées en « Envoi incertain » : {$pending}.", self::SUCCESS);
    }

    /**
     * Pourquoi la base en service ne se remplace pas, ou null.
     */
    private function refusal(Connection $live): ?string
    {
        $tables = (int) $live->scalar("select count(*) from pg_tables where schemaname = 'public'");

        if ($tables > 0 && ! $this->option('overwrite')) {
            return 'La base contient déjà des données. Relancez avec --overwrite pour la remplacer.';
        }

        $others = (int) $live->scalar(
            "select count(*) from pg_stat_activity
            where datname = current_database() and pid <> pg_backend_pid() and backend_type = 'client backend'",
        );

        return $others > 0 ? "Arrêtez d'abord les services : la base est utilisée." : null;
    }

    /**
     * L'export de la base, puis les pièces jointes : un fichier présent est
     * réécrit, un fichier en plus reste.
     */
    private function restoreFiles(string $snapshot): void
    {
        // Jamais un export resté d'une autre restauration.
        File::delete(BackupTools::dumpFile());
        File::ensureDirectoryExists(BackupTools::dumpDirectory(), 0700);

        foreach ([
            'export de la base' => BackupTools::dumpDirectory(),
            'pièces jointes' => BackupTools::attachmentsDirectory(),
        ] as $step => $folder) {
            $this->step = $step;
            BackupTools::restic($step, ['restore', "{$snapshot}:{$folder}", '--target', $folder]);
        }
    }

    /**
     * @param  array<string, mixed>  $live  réglages de la base en service
     * @return int réponses passées en « Envoi incertain »
     */
    private function replaceDatabase(array $live): int
    {
        $name = (string) $live['database'];
        $side = "{$name}_restore";
        $before = "{$name}_before";

        $this->step = 'préparation de la base';
        $maintenance = DB::connection(self::MAINTENANCE);
        $sideConnection = $this->connectionTo(self::SIDE, $live, $side);

        // Restes d'une restauration interrompue.
        $this->drop($maintenance, $side);
        $this->drop($maintenance, $before);

        $created = false;

        try {
            $this->ddl($maintenance, 'create database %s template template0', $side);
            $created = true;

            $this->step = 'restauration de la base';
            BackupTools::postgres($this->step, [
                'pg_restore', '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges',
                '--dbname='.$side, BackupTools::dumpFile(),
            ], $sideConnection->getConfig());

            $this->step = 'réponses en attente';
            $pending = $this->markPendingReplies($sideConnection);
            DB::purge(self::SIDE);

            // Avant l'échange : un arrêt ici laisse l'ancienne base et des files
            // vides, que la reprise du travail perdu répare (Q82).
            $this->step = 'files Redis';
            Redis::connection('default')->flushdb();
            Redis::connection('cache')->flushdb();

            // Les deux renommages réussissent ensemble ou pas du tout.
            $this->step = 'échange des bases';
            $maintenance->transaction(function () use ($maintenance, $name, $side, $before): void {
                $this->ddl($maintenance, 'alter database %s rename to %s', $name, $before);
                $this->ddl($maintenance, 'alter database %s rename to %s', $side, $name);
            });
            $created = false;
        } finally {
            if ($created) {
                DB::purge(self::SIDE);
                $this->tryDrop($maintenance, $side);
            }
        }

        // La restauration est faite : un échec ici ne l'annule pas.
        if (! $this->tryDrop($maintenance, $before)) {
            $this->say("L'ancienne base n'a pas pu être supprimée ; la prochaine restauration la supprimera.", self::FAILURE);
        }

        return $pending;
    }

    /**
     * `name` est explicite : hérité de la base en service, il y ramènerait la
     * connexion à la première reconnexion.
     *
     * @param  array<string, mixed>  $live  réglages de la base en service
     */
    private function connectionTo(string $name, array $live, string $database): Connection
    {
        config(["database.connections.{$name}" => [...$live, 'name' => $name, 'url' => null, 'database' => $database]]);

        return DB::connection($name);
    }

    /**
     * Seules les réponses en attente changent, sans toucher `updated_at` : deux
     * restaurations donnent la même base. Aucun événement, donc aucune
     * notification.
     */
    private function markPendingReplies(Connection $side): int
    {
        return $side->table('messages')
            ->where('direction', MessageDirection::Outgoing->value)
            ->where('send_status', SendStatus::Pending->value)
            ->update([
                'send_status' => SendStatus::Failed->value,
                'send_failure' => SendFailure::Uncertain->value,
                'error_message' => null,
            ]);
    }

    private function drop(Connection $maintenance, string $database): void
    {
        $this->ddl($maintenance, 'drop database if exists %s with (force)', $database);
    }

    private function tryDrop(Connection $maintenance, string $database): bool
    {
        try {
            $this->drop($maintenance, $database);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Un nom de base ne se passe pas en paramètre : il est cité ici.
     */
    private function ddl(Connection $maintenance, string $statement, string ...$databases): void
    {
        $maintenance->getPdo()->exec(sprintf($statement, ...array_map(
            fn (string $database): string => '"'.str_replace('"', '""', $database).'"',
            $databases,
        )));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function refuse(string $sentence, array $context = []): int
    {
        return $this->say($sentence, self::FAILURE, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function say(string $sentence, int $code, array $context = []): int
    {
        $this->line($sentence);
        Log::log($code === self::SUCCESS ? 'info' : 'error', $sentence, $context);

        return $code;
    }
}
