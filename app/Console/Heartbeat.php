<?php

namespace App\Console;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Signes de vie des workers et du scheduler, lus par `sav:health` (Q82) : une
 * date par nom dans le cache. Chaque worker l'écrit à chaque tour de boucle,
 * sous le nom de chacune de ses files.
 */
class Heartbeat
{
    public const SCHEDULER = 'scheduler';

    /** Dernière sauvegarde réussie, et dernier échec depuis (Q81). */
    public const BACKUP = 'backup';

    public const BACKUP_FAILURE = 'backup-failure';

    /**
     * Ne lève jamais : un cache indisponible ne doit arrêter ni un worker ni le
     * scheduler.
     */
    public static function beat(string ...$names): void
    {
        try {
            foreach ($names as $name) {
                Cache::forever(self::key($name), now()->getTimestamp());
            }
        } catch (Throwable) {
            // Sans signe de vie, `sav:health` le dira.
        }
    }

    /**
     * Âge en secondes du dernier signe de vie, ou null sans aucun.
     */
    public static function age(string $name): ?int
    {
        $at = Cache::get(self::key($name));

        return is_numeric($at) ? max(0, now()->getTimestamp() - (int) $at) : null;
    }

    /**
     * Date (UTC) du dernier signe de vie, ou null sans aucun.
     */
    public static function at(string $name): ?CarbonImmutable
    {
        $at = Cache::get(self::key($name));

        return is_numeric($at) ? CarbonImmutable::createFromTimestampUTC((int) $at) : null;
    }

    /**
     * Ne lève jamais, comme `beat()`.
     */
    public static function forget(string $name): void
    {
        try {
            Cache::forget(self::key($name));
        } catch (Throwable) {
            // Sans cache, `sav:health` le dira.
        }
    }

    private static function key(string $name): string
    {
        return "sav:heartbeat:{$name}";
    }
}
