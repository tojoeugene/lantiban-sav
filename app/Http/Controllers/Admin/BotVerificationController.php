<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Telegram\Actions\CheckBotConnection;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramApiException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class BotVerificationController extends Controller
{
    public function store(TelegramBot $bot, CheckBotConnection $checkConnection): RedirectResponse
    {
        try {
            $checkConnection->handle($bot);
        } catch (TelegramApiException $e) {
            Log::warning('Telegram connection check failed', ['bot_id' => $bot->id, ...$e->logContext()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Telegram n\'a pas pu être joint. Réessayez.']);

            return to_route('admin.bots.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vérification terminée.']);

        return to_route('admin.bots.index');
    }
}
