<?php

namespace App\Console;

/**
 * Remplissage d'un disque, pour `sav:health` (Q82). Une classe à part : les
 * tests la remplacent.
 */
class DiskUsage
{
    /**
     * Part occupée, en pour cent arrondis au-dessus (comme `df`), ou null si le
     * chemin ne se lit pas.
     */
    public function percent(string $path): ?int
    {
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if ($total === false || $free === false || $total <= 0) {
            return null;
        }

        return (int) ceil(($total - $free) * 100 / $total);
    }
}
