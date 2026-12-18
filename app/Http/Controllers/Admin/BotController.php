<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Actions\RegisterBot;
use App\Domain\Telegram\Actions\UpdateBot;
use App\Domain\Telegram\Models\TelegramBot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBotRequest;
use App\Http\Requests\Admin\UpdateBotRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BotController extends Controller
{
    public function index(): Response
    {
        $bots = TelegramBot::query()->orderBy('name')->orderBy('id')->get();
        $teams = Team::query()->orderBy('name')->get(['id', 'name']);

        // Props champ par champ : jamais le modèle entier (INV-4).
        return Inertia::render('admin/Bots', [
            'bots' => $bots->map(fn (TelegramBot $bot): array => [
                'id' => $bot->id,
                'name' => $bot->name,
                'username' => $bot->username,
                'telegramBotId' => $bot->telegram_bot_id,
                'defaultTeamId' => $bot->default_team_id,
                'status' => $bot->status->value,
                'webhookLastErrorAt' => $bot->webhook_last_error_at?->utc()->toIso8601ZuluString(),
                'statusCheckedAt' => $bot->status_checked_at?->utc()->toIso8601ZuluString(),
                'tokenRegisteredAt' => $bot->token_registered_at?->utc()->toIso8601ZuluString(),
            ])->all(),
            'teams' => $teams->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => $team->name,
            ])->all(),
        ]);
    }

    public function store(StoreBotRequest $request, RegisterBot $registerBot): RedirectResponse
    {
        $registerBot->handle(
            $request->string('name')->toString(),
            $request->string('token')->toString(),
            $request->team(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bot ajouté.']);

        return to_route('admin.bots.index');
    }

    public function update(UpdateBotRequest $request, TelegramBot $bot, UpdateBot $updateBot): RedirectResponse
    {
        $updateBot->handle($bot, $request->string('name')->toString(), $request->team());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bot enregistré.']);

        return to_route('admin.bots.index');
    }
}
