<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vérifie le token puis le webhook d'un bot et enregistre l'état (E02-REQ-07).
 */
class CheckBotConnection
{
    public function __construct(private readonly TelegramClient $client) {}

    /**
     * @throws TelegramApiException quand Telegram est injoignable : rien n'est modifié.
     */
    public function handle(TelegramBot $bot): BotStatus
    {
        $lastErrorAt = null;

        try {
            $this->client->getMe($bot->token());
            $info = $this->client->getWebhookInfo($bot->token());

            if (($info['url'] ?? '') !== $bot->webhookUrl()) {
                $status = BotStatus::WebhookNotConfigured;
            } elseif (isset($info['last_error_date'])) {
                $status = BotStatus::WebhookError;
                $lastErrorAt = Carbon::createFromTimestampUTC((int) $info['last_error_date']);
            } else {
                $status = BotStatus::Connected;
            }
        } catch (TelegramApiException $e) {
            if (! $e->isTokenRejected()) {
                throw $e;
            }

            $status = BotStatus::TokenRejected;
        }

        DB::transaction(function () use ($bot, $status, $lastErrorAt): void {
            $bot->forceFill([
                'status' => $status,
                'status_checked_at' => now(),
                ...($lastErrorAt === null ? [] : ['webhook_last_error_at' => $lastErrorAt]),
            ])->save();
        });

        return $status;
    }
}
