<?php

namespace App\Console\Commands;

use App\Console\DiskUsage;
use App\Console\Heartbeat;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\ProcessUpdate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Redis\Connectors\PhpRedisConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDO;
use Throwable;

/**
 * Contrôle d'état de l'installation (Q82) : une ligne par composant, un code de
 * sortie non nul au moindre défaut. N'affiche que des phrases fixes et des
 * chiffres, jamais le message d'une exception (INV-4). Les attentes réseau sont
 * courtes : la commande sert quand quelque chose ne répond pas.
 */
class HealthCommand extends Command
{
    /** Attente maximale d'une connexion ou d'une réponse, en secondes. */
    private const TIMEOUT = 2;

    /** Au-delà, un worker est tenu pour arrêté : son job le plus long dure 80 s. */
    private const WORKER_STALE_SECONDS = 120;

    /** Le scheduler écrit son signe de vie chaque minute. */
    private const SCHEDULER_STALE_SECONDS = 180;

    /** Seuil du disque, en pour cent : au-delà, c'est un défaut. */
    private const DISK_THRESHOLD = 80;

    /** La sauvegarde est quotidienne (Q81) : au-delà, une nuit a été manquée. */
    private const BACKUP_STALE_SECONDS = 26 * 3600;

    /**
     * Services et nom du signe de vie qui les représente, avec son délai.
     *
     * @var array<string, array{0: string, 1: int}>
     */
    private const SERVICES = [
        'queue-telegram' => ['telegram-inbound', self::WORKER_STALE_SECONDS],
        'queue-default' => ['default', self::WORKER_STALE_SECONDS],
        'scheduler' => [Heartbeat::SCHEDULER, self::SCHEDULER_STALE_SECONDS],
    ];

    /**
     * @var string
     */
    protected $signature = 'sav:health';

    /**
     * @var string
     */
    protected $description = "Contrôle l'état de chaque composant de l'installation";

    private bool $healthy = true;

    public function handle(DiskUsage $disk): int
    {
        $this->healthy = true;

        $database = $this->databaseAnswers();
        $this->report('Base de données', $database, $database ? 'OK' : 'ne répond pas');

        $redis = $this->redisAnswers();
        $this->report('Redis', $redis, $redis ? 'OK' : 'ne répond pas');

        $reverb = $this->reverbAnswers();
        $this->report('Reverb', $reverb, $reverb ? 'OK' : 'ne répond pas');

        foreach (self::SERVICES as $service => [$name, $limit]) {
            $this->checkHeartbeat($service, $name, $limit, $redis);
        }

        $this->checkBackup($redis);
        $this->checkDisk($disk);
        $this->checkFailures($database);

        return $this->healthy ? self::SUCCESS : self::FAILURE;
    }

    private function report(string $label, bool $ok, string $text): void
    {
        $this->healthy = $this->healthy && $ok;
        $this->line("{$label} : {$text}");
    }

    /**
     * Connexion à part, avec une attente courte ; `ATTR_TIMEOUT` règle le délai
     * de connexion de PostgreSQL.
     */
    private function databaseAnswers(): bool
    {
        config(['database.connections.health' => [
            ...(array) config('database.connections.'.config('database.default')),
            'options' => [PDO::ATTR_TIMEOUT => self::TIMEOUT],
        ]]);

        try {
            DB::connection('health')->select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            DB::purge('health');
        }
    }

    private function redisAnswers(): bool
    {
        try {
            (new PhpRedisConnector)->connect(
                [
                    ...(array) config('database.redis.default'),
                    'timeout' => self::TIMEOUT,
                    'read_timeout' => self::TIMEOUT,
                    'max_retries' => 0,
                ],
                (array) config('database.redis.options'),
            )->command('ping');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function reverbAnswers(): bool
    {
        $options = (array) config('reverb.apps.apps.0.options');
        $url = sprintf(
            '%s://%s:%d/up',
            $options['scheme'] ?? 'http',
            $options['host'] ?? '',
            $options['port'] ?? 8080,
        );

        try {
            return Http::connectTimeout(self::TIMEOUT)->timeout(self::TIMEOUT)->get($url)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Les signes de vie vivent dans le cache : sans Redis, ils ne disent rien.
     */
    private function checkHeartbeat(string $service, string $name, int $limit, bool $redis): void
    {
        if (! $redis) {
            $this->report($service, false, 'non vérifié (Redis ne répond pas)');

            return;
        }

        try {
            $age = Heartbeat::age($name);
        } catch (Throwable) {
            $this->report($service, false, 'non vérifié (cache illisible)');

            return;
        }

        if ($age === null) {
            $this->report($service, false, 'aucun signe de vie');
        } elseif ($age > $limit) {
            $this->report($service, false, "aucun signe de vie depuis {$age} s");
        } else {
            $this->report($service, true, 'OK');
        }
    }

    /**
     * Les dates de la sauvegarde vivent elles aussi dans le cache.
     */
    private function checkBackup(bool $redis): void
    {
        if (! $redis) {
            $this->report('Sauvegarde', false, 'non vérifié (Redis ne répond pas)');

            return;
        }

        try {
            $success = Heartbeat::at(Heartbeat::BACKUP);
            $failure = Heartbeat::at(Heartbeat::BACKUP_FAILURE);
        } catch (Throwable) {
            $this->report('Sauvegarde', false, 'non vérifié (cache illisible)');

            return;
        }

        $last = $success === null ? 'aucune réussite' : 'dernière réussite le '.$this->displayDate($success);

        if ($failure !== null) {
            $this->report('Sauvegarde', false, 'en échec le '.$this->displayDate($failure).", {$last}");
        } elseif ($success === null) {
            $this->report('Sauvegarde', false, $last);
        } elseif (now()->getTimestamp() - $success->getTimestamp() > self::BACKUP_STALE_SECONDS) {
            $this->report('Sauvegarde', false, "{$last}, il y a plus de 26 h");
        } else {
            $this->report('Sauvegarde', true, "OK, {$last}");
        }
    }

    private function displayDate(CarbonImmutable $date): string
    {
        $local = $date->setTimezone((string) config('sav.display_timezone'));

        return $local->format('d/m/Y').' à '.$local->format('H:i');
    }

    private function checkDisk(DiskUsage $disk): void
    {
        $percent = $disk->percent((string) config('filesystems.disks.attachments.root'));

        if ($percent === null) {
            $this->report('Disque', false, 'non vérifié (dossier des pièces jointes illisible)');
        } elseif ($percent > self::DISK_THRESHOLD) {
            $this->report('Disque', false, "{$percent} % utilisé (seuil ".self::DISK_THRESHOLD.' %)');
        } else {
            $this->report('Disque', true, "{$percent} % utilisé");
        }
    }

    /**
     * Chaque échec compte une fois : les updates `failed`, plus les travaux
     * abandonnés autres que le traitement d'un update, sinon un update rejoué
     * avec succès laisserait la commande en défaut.
     */
    private function checkFailures(bool $database): void
    {
        if (! $database) {
            $this->report('Échecs', false, 'non vérifié (base de données indisponible)');

            return;
        }

        try {
            $updates = TelegramUpdate::query()->where('status', UpdateStatus::Failed)->count();
            $jobs = DB::table((string) config('queue.failed.table'))
                ->pluck('payload')
                ->reject(function (mixed $payload): bool {
                    $decoded = json_decode((string) $payload, true);

                    return is_array($decoded) && ($decoded['displayName'] ?? null) === ProcessUpdate::class;
                })
                ->count();
        } catch (Throwable) {
            $this->report('Échecs', false, 'non vérifié (lecture impossible)');

            return;
        }

        if ($updates === 0 && $jobs === 0) {
            $this->report('Échecs', true, 'aucun');

            return;
        }

        $this->report('Échecs', false, "{$jobs} travail(x) en échec, {$updates} update(s) en échec");
    }
}
