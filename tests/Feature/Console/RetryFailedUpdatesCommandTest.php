<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramUpdate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Rejeu des updates `failed` (E06-REQ-14, Q82).
const RF_SECRET = 'retry-failed-secret-0123456789';

/**
 * Update reçu puis mis en échec, sans job en file.
 *
 * @param  array<string, mixed>  $payload
 */
function failedUpdate(TelegramBot $bot, array $payload): TelegramUpdate
{
    config(['queue.default' => 'database']);
    postTelegramUpdate($bot, $payload, RF_SECRET)->assertOk();
    DB::table('jobs')->delete();

    $update = TelegramUpdate::query()->where('update_id', $payload['update_id'])->sole();
    $update->forceFill(['status' => UpdateStatus::Failed, 'error_message' => 'RuntimeException', 'attempts' => 3])->save();

    return $update;
}

/**
 * @return array<string, mixed>
 */
function updateWithoutSender(): array
{
    $payload = telegramUpdate('private_text');
    unset($payload['message']['from']);

    return $payload;
}

it('replays a failed update once its cause is fixed, and only once', function () {
    $broken = true;
    Conversation::creating(function () use (&$broken): void {
        if ($broken) {
            throw new RuntimeException('boom');
        }
    });
    config(['queue.default' => 'database']);
    postTelegramUpdate(telegramBotWithSecret(RF_SECRET), telegramUpdate('private_text'), RF_SECRET)->assertOk();
    runWorkerThreeTimes();
    $update = TelegramUpdate::query()->sole();
    expect($update->status)->toBe(UpdateStatus::Failed);
    $broken = false;

    $this->artisan('sav:retry-failed-updates')
        ->expectsOutput('1 update(s) rejoué(s) avec succès, 0 en échec.')
        ->assertSuccessful();
    $this->artisan('sav:retry-failed-updates')
        ->expectsOutput('0 update(s) rejoué(s) avec succès, 0 en échec.')
        ->assertSuccessful();

    expect($update->fresh()->status)->toBe(UpdateStatus::Processed)
        ->and($update->fresh()->error_message)->toBeNull()
        ->and(Message::query()->count())->toBe(1);
});

it('leaves an update whose cause remains in failed with its new error, and counts it', function () {
    $update = failedUpdate(telegramBotWithSecret(RF_SECRET), updateWithoutSender());

    $code = Artisan::call('sav:retry-failed-updates');

    expect($code)->toBe(1)
        ->and(trim(Artisan::output()))->toBe('0 update(s) rejoué(s) avec succès, 1 en échec.')
        ->and($update->fresh()->status)->toBe(UpdateStatus::Failed)
        ->and($update->fresh()->error_message)->toBe('MalformedUpdate: message.from missing')
        ->and(Message::query()->count())->toBe(0)
        // Rejeu dans le processus : aucun travail abandonné en plus.
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('goes on after a failure, oldest first, and counts an ignored update as replayed', function () {
    $bot = telegramBotWithSecret(RF_SECRET);
    $broken = failedUpdate($bot, updateWithoutSender());
    $this->travel(1)->minutes();
    $good = failedUpdate($bot, telegramUpdate('private_text_second'));
    $unsupported = failedUpdate($bot, telegramUpdate('channel_post'));
    $order = [];
    TelegramUpdate::retrieved(function (TelegramUpdate $update) use (&$order): void {
        // `ProcessUpdate::failed()` relit aussi la seule colonne du bot.
        if ($update->getKey() !== null) {
            $order[$update->getKey()] = true;
        }
    });

    $this->artisan('sav:retry-failed-updates')
        ->expectsOutput('2 update(s) rejoué(s) avec succès, 1 en échec.')
        ->assertFailed();

    expect(array_keys($order))->toBe([$broken->id, $good->id, $unsupported->id])
        ->and($broken->fresh()->status)->toBe(UpdateStatus::Failed)
        ->and($good->fresh()->status)->toBe(UpdateStatus::Processed)
        ->and($unsupported->fresh()->status)->toBe(UpdateStatus::Ignored);
});

it('does not touch an update that has not failed', function (UpdateStatus $status) {
    $update = failedUpdate(telegramBotWithSecret(RF_SECRET), telegramUpdate('private_text'));
    $update->forceFill(['status' => $status, 'error_message' => null])->save();
    $before = $update->fresh()->toArray();

    $this->artisan('sav:retry-failed-updates')
        ->expectsOutput('0 update(s) rejoué(s) avec succès, 0 en échec.')
        ->assertSuccessful();

    expect($update->fresh()->toArray())->toBe($before)
        ->and(Message::query()->count())->toBe(0);
})->with([UpdateStatus::Processed, UpdateStatus::Ignored, UpdateStatus::Received]);
