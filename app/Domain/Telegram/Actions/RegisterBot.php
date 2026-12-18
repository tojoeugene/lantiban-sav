<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Actions\Concerns\VerifiesBotToken;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute un bot : vérification du token (`getMe`), enregistrement chiffré,
 * déclaration du webhook puis première vérification (E02-REQ-01 à 06).
 * Les appels à Telegram se font hors transaction.
 */
class RegisterBot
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
    public function handle(string $name, #[\SensitiveParameter] string $token, Team $team): TelegramBot
    {
        $me = $this->identify($this->client, $token);

        if (TelegramBot::query()->where('telegram_bot_id', $me['id'])->exists()) {
            throw $this->alreadyRegistered();
        }

        try {
            $bot = DB::transaction(function () use ($name, $token, $team, $me): TelegramBot {
                $bot = new TelegramBot([
                    'name' => $name,
                    'telegram_bot_id' => $me['id'],
                    'username' => $me['username'] ?? null,
                    'default_team_id' => $team->id,
                    'status' => BotStatus::WebhookNotConfigured,
                    'token_registered_at' => now(),
                ]);
                $bot->setToken($token)->save();

                return $bot;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->alreadyRegistered();
        }

        $this->declareWebhook->handle($bot);

        try {
            $this->checkConnection->handle($bot);
        } catch (TelegramApiException $e) {
            Log::warning('Telegram connection check failed', ['bot_id' => $bot->id, ...$e->logContext()]);
        }

        return $bot;
    }

    private function alreadyRegistered(): ValidationException
    {
        return ValidationException::withMessages(['token' => 'Ce bot est déjà enregistré.']);
    }
}
