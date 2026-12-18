<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Actions\Concerns\VerifiesBotToken;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Remplace le token d'un bot par un token accepté de ce même bot, puis
 * déclare de nouveau le webhook (E02-REQ-04, 05, 06). Le même token soumis à
 * nouveau est accepté : c'est le moyen de déclarer le webhook une fois le
 * HTTPS disponible (Q37).
 */
class ReplaceBotToken
{
    use VerifiesBotToken;

    public function __construct(
        private readonly TelegramClient $client,
        private readonly DeclareWebhook $declareWebhook,
        private readonly CheckBotConnection $checkConnection,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(TelegramBot $bot, #[\SensitiveParameter] string $token): TelegramBot
    {
        $me = $this->identify($this->client, $token);

        if ($me['id'] !== $bot->telegram_bot_id) {
            throw ValidationException::withMessages(['token' => 'Ce token appartient à un autre bot Telegram.']);
        }

        $bot = DB::transaction(function () use ($bot, $token, $me): TelegramBot {
            $locked = TelegramBot::query()->lockForUpdate()->findOrFail($bot->id);
            $locked->setToken($token)->forceFill([
                'username' => $me['username'] ?? $locked->username,
                'token_registered_at' => now(),
            ])->save();

            return $locked;
        });

        $this->declareWebhook->handle($bot);

        try {
            $this->checkConnection->handle($bot);
        } catch (TelegramApiException $e) {
            Log::warning('Telegram connection check failed', ['bot_id' => $bot->id, ...$e->logContext()]);

            // Q37 : le token est remplacé mais le webhook n'a pas pu être vérifié.
            DB::transaction(function () use ($bot): void {
                $bot->forceFill(['status' => BotStatus::WebhookNotConfigured])->save();
            });
        }

        return $bot;
    }
}
