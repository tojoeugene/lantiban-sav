<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Telegram\Actions\ReplaceBotToken;
use App\Domain\Telegram\Models\TelegramBot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReplaceBotTokenRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class BotTokenController extends Controller
{
    public function update(ReplaceBotTokenRequest $request, TelegramBot $bot, ReplaceBotToken $replaceBotToken): RedirectResponse
    {
        $replaceBotToken->handle($bot, $request->string('token')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token remplacé.']);

        return to_route('admin.bots.index');
    }
}
