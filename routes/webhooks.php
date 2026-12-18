<?php

use App\Http\Controllers\Webhooks\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Points d'entrée de Telegram : hors du groupe `web` (ni session, ni CSRF, ni
 * Inertia, ni EnsureUserIsActive). Le secret du bot est vérifié par le
 * contrôleur (E02-REQ-09).
 */
Route::post('/webhooks/telegram/{bot}', TelegramWebhookController::class)
    // 18 chiffres au plus : un identifiant plus long ne tient pas dans un entier PHP.
    ->where('bot', '[0-9]{1,18}')
    ->name('webhooks.telegram');
