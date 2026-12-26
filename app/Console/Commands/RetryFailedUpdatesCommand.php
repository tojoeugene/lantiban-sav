<?php

namespace App\Console\Commands;

use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\ProcessUpdate;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rejoue les updates `failed`, une fois leur cause corrigée (Q82), du plus
 * ancien au plus récent et dans le processus de la commande : le résultat est
 * connu à la fin. Un update qui échoue encore redevient `failed` avec sa
 * nouvelle erreur. Sans risque à relancer : le traitement est idempotent (R11).
 */
class RetryFailedUpdatesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sav:retry-failed-updates';

    /**
     * @var string
     */
    protected $description = 'Rejoue les updates Telegram en échec';

    public function handle(): int
    {
        $ids = TelegramUpdate::query()
            ->where('status', UpdateStatus::Failed)
            ->orderBy('received_at')
            ->orderBy('id')
            ->pluck('id');

        $replayed = 0;
        $failed = 0;

        foreach ($ids as $id) {
            // Gardée : une seconde commande lancée en même temps ne le reprend pas.
            $claimed = TelegramUpdate::query()
                ->whereKey($id)
                ->where('status', UpdateStatus::Failed)
                ->update(['status' => UpdateStatus::Received, 'error_message' => null]);

            if ($claimed === 0) {
                continue;
            }

            try {
                ProcessUpdate::dispatchSync($id);
            } catch (Throwable) {
                // Le job a déjà remis l'update `failed` avec une erreur sans
                // contenu ; rien de l'exception n'est affiché (INV-4).
            }

            // Le résultat se lit sur la ligne, pas sur l'absence d'exception.
            $status = TelegramUpdate::query()->whereKey($id)->value('status');

            if ($status === UpdateStatus::Processed || $status === UpdateStatus::Ignored) {
                $replayed++;
            } else {
                $failed++;
            }
        }

        $this->info("{$replayed} update(s) rejoué(s) avec succès, {$failed} en échec.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
