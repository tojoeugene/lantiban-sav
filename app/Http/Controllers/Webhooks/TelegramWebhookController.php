<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Telegram\Actions\IngestUpdate;
use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Models\TelegramBot;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook propre à chaque bot (E02-REQ-09). Hors du groupe `web` : ni session,
 * ni CSRF, ni Inertia. Aucune réponse ni journal ne contient le secret, le
 * token ou le contenu de l'update (INV-4).
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, int $bot, IngestUpdate $ingest): JsonResponse
    {
        $model = TelegramBot::query()->find($bot);

        if ($model === null) {
            return response()->json(['ok' => false], 404);
        }

        $secret = $model->webhook_secret;
        $header = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if ($secret === null || $secret === '' || ! is_string($header) || ! hash_equals($secret, $header)) {
            return response()->json(['ok' => false], 403);
        }

        // Le contenu brut, pas `$request->json()` : les middlewares globaux
        // (TrimStrings, ConvertEmptyStringsToNull) réécriraient les valeurs.
        $body = $request->getContent();
        $update = json_decode($body, true);

        if (! is_array($update)) {
            return response()->json(['ok' => false], 422);
        }

        try {
            $ingest->handle($model, $update, $body);
        } catch (MalformedUpdate) {
            return response()->json(['ok' => false], 422);
        }

        return response()->json(['ok' => true]);
    }
}
