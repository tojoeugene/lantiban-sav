<?php

namespace App\Console\Commands;

use App\Domain\Telegram\Actions\IngestUpdate;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Exceptions\UpdateFailed;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Console\Command;

/**
 * Remplace le webhook en développement (Q07) : lit `getUpdates` et passe
 * chaque update par `IngestUpdate`, comme le webhook (AD-9). Refusée en
 * production ; ne supprime jamais un webhook. Ni la sortie ni les journaux ne
 * contiennent le token ni le texte des messages (INV-4).
 */
class TelegramPollCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'telegram:poll {bot : id du bot} {--once : un seul appel à getUpdates} {--timeout=25 : secondes d\'attente côté Telegram}';

    /**
     * @var string
     */
    protected $description = 'Récupère les updates d\'un bot avec getUpdates (développement seulement)';

    public function handle(TelegramClient $client, IngestUpdate $ingest): int
    {
        if (app()->isProduction()) {
            $this->error('telegram:poll est réservé au développement : refusé avec APP_ENV=production.');

            return self::FAILURE;
        }

        $bot = TelegramBot::query()->find((int) $this->argument('bot'));

        if ($bot === null) {
            $this->error('Bot introuvable.');

            return self::FAILURE;
        }

        $timeout = max(0, (int) $this->option('timeout'));
        $last = TelegramUpdate::query()->where('telegram_bot_id', $bot->id)->max('update_id');
        $offset = $last === null ? null : (int) $last + 1;

        do {
            try {
                $updates = $client->getUpdates($bot->token(), $offset, $timeout);
            } catch (TelegramApiException $e) {
                if ($e->errorCode === 409) {
                    $this->error('Un webhook est actif pour ce bot : Telegram refuse getUpdates. Le webhook n\'a pas été supprimé.');
                } else {
                    $this->error('Telegram n\'a pas pu être joint ('.($e->errorCode ?? 'connexion').').');
                }

                return self::FAILURE;
            }

            $new = 0;
            foreach ($updates as $position => $update) {
                try {
                    if ($ingest->handle($bot, $update) !== null) {
                        $new++;
                    }
                } catch (MalformedUpdate) {
                    $this->warn('Update n° '.($position + 1).' ignoré : mal formé.');

                    continue;
                } catch (UpdateFailed $e) {
                    $this->error('Enregistrement impossible : '.$e->getMessage());

                    return self::FAILURE;
                }

                $offset = max($offset ?? 0, (int) $update['update_id'] + 1);
            }

            $this->info(count($updates).' update(s) reçu(s), '.$new.' nouveau(x).');
        } while (! $this->option('once'));

        return self::SUCCESS;
    }
}
