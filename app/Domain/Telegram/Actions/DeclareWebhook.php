<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Déclare à Telegram l'adresse webhook du bot avec un nouveau secret aléatoire
 * (E02-REQ-06, Q37). Le secret n'est enregistré que si Telegram accepte ; un
 * refus (pas de HTTPS en développement) est journalisé, jamais remonté.
 */
class DeclareWebhook
{
    public function __construct(private readonly TelegramClient $client) {}

    public function handle(TelegramBot $bot): bool
    {
        $secret = Str::random(64);

        try {
            $this->client->setWebhook($bot->token(), $bot->webhookUrl(), $secret);
        } catch (TelegramApiException $e) {
            Log::warning('Telegram webhook declaration failed', ['bot_id' => $bot->id, ...$e->logContext()]);

            return false;
        }

        DB::transaction(function () use ($bot, $secret): void {
            $bot->forceFill(['webhook_secret' => $secret])->save();
        });

        return true;
    }
}
