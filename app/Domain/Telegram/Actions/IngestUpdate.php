<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Exceptions\UpdateFailed;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\ProcessUpdate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Point d'entrée unique des updates, utilisé par le webhook et par
 * `telegram:poll` (AD-9) : enregistre l'update brut une seule fois par bot
 * (`ON CONFLICT DO NOTHING`), puis met son traitement en file.
 */
class IngestUpdate
{
    /**
     * @param  array<mixed>  $update  l'update décodé, pour le routage seulement
     * @param  string|null  $rawBody  corps JSON reçu, conservé tel quel : décoder puis ré-encoder
     *                                transformerait chaque objet vide `{}` en `[]`
     * @return TelegramUpdate|null l'update nouvellement enregistré, ou null pour un doublon
     *
     * @throws MalformedUpdate si `update_id` n'est pas un entier
     * @throws UpdateFailed si l'enregistrement ou la mise en file échoue
     */
    public function handle(TelegramBot $bot, array $update, ?string $rawBody = null): ?TelegramUpdate
    {
        $updateId = $update['update_id'] ?? null;

        if (! is_int($updateId)) {
            throw new MalformedUpdate('update_id missing or not an integer');
        }

        $type = 'unknown';
        foreach (array_keys($update) as $key) {
            if ($key !== 'update_id') {
                $type = (string) $key;
                break;
            }
        }

        try {
            // La mise en file est dans la transaction : si elle échoue, la ligne
            // est annulée et Telegram renvoie l'update, au lieu de le laisser
            // `received` sans traitement. Un worker plus rapide que la validation
            // ne trouve pas la ligne et réessaie après son délai.
            return DB::transaction(function () use ($bot, $updateId, $type, $update, $rawBody): ?TelegramUpdate {
                $inserted = TelegramUpdate::query()->insertOrIgnore([
                    'telegram_bot_id' => $bot->id,
                    'update_id' => $updateId,
                    'update_type' => substr($type, 0, 64),
                    'payload' => $rawBody ?? json_encode($update, JSON_THROW_ON_ERROR),
                    'status' => UpdateStatus::Received->value,
                    'attempts' => 0,
                    'received_at' => now(),
                ]);

                if ($inserted === 0) {
                    return null;
                }

                $row = TelegramUpdate::query()
                    ->where('telegram_bot_id', $bot->id)
                    ->where('update_id', $updateId)
                    ->firstOrFail();

                ProcessUpdate::dispatch($row->id);

                return $row;
            });
        } catch (QueryException $e) {
            throw UpdateFailed::from($e);
        }
    }
}
