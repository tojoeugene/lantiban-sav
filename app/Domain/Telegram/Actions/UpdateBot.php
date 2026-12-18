<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use Illuminate\Support\Facades\DB;

/**
 * Renomme un bot et change son équipe par défaut, sans appel à Telegram
 * (E02-REQ-04). La nouvelle équipe vaut pour les conversations créées ensuite.
 */
class UpdateBot
{
    public function handle(TelegramBot $bot, string $name, Team $team): TelegramBot
    {
        return DB::transaction(function () use ($bot, $name, $team): TelegramBot {
            $locked = TelegramBot::query()->lockForUpdate()->findOrFail($bot->id);
            $locked->forceFill(['name' => $name, 'default_team_id' => $team->id])->save();

            return $locked;
        });
    }
}
