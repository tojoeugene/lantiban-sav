<?php

use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

const CLIENT_TEST_TOKEN = '7000000001:TEST-client-token-value';

/**
 * Capture les journaux écrits pendant le test.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function captureLogs(): ArrayObject
{
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logs): void {
        $logs->append($event);
    });

    return $logs;
}

it('returns the identity of the bot', function () {
    fakeTelegram(['getMe' => 'getMe.ok']);

    $me = app(TelegramClient::class)->getMe(CLIENT_TEST_TOKEN);

    expect($me['id'])->toBe(7000000001)
        ->and($me['username'])->toBe('LantibanSAV_bot');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/getMe');
});

it('sends the webhook address and the secret', function () {
    fakeTelegram(['setWebhook' => 'setWebhook.ok']);

    app(TelegramClient::class)->setWebhook(CLIENT_TEST_TOKEN, 'https://sav.example.test/webhooks/telegram/1', 'secret-value');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook')
        && $request['url'] === 'https://sav.example.test/webhooks/telegram/1'
        && $request['secret_token'] === 'secret-value'
        && $request['allowed_updates'] === ['message', 'edited_message', 'my_chat_member', 'chat_member']);
});

it('returns the webhook info', function () {
    fakeTelegram(['getWebhookInfo' => 'getWebhookInfo.error'], 'https://sav.example.test/webhooks/telegram/1');

    $info = app(TelegramClient::class)->getWebhookInfo(CLIENT_TEST_TOKEN);

    expect($info['url'])->toBe('https://sav.example.test/webhooks/telegram/1')
        ->and($info['last_error_date'])->toBe(1797586320);
});

it('throws a sanitized exception and logs nothing sensitive when Telegram fails', function (string $fixture, ?int $code, bool $rejected) {
    $logs = captureLogs();
    fakeTelegram(['getMe' => $fixture]);

    try {
        app(TelegramClient::class)->getMe(CLIENT_TEST_TOKEN);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe($code)
            ->and($e->isTokenRejected())->toBe($rejected)
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)
            ->and((string) $e)->not->toContain('api.telegram.org')
            ->and($e->getMessage())->not->toContain(CLIENT_TEST_TOKEN);
    }

    foreach ($logs as $log) {
        expect($log->message)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org')
            ->and(json_encode($log->context))->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
})->with([
    'unauthorized' => ['getMe.unauthorized', 401, true],
    'server error' => ['getMe.server_error', 500, false],
]);

it('throws a sanitized exception on a connection error', function () {
    $logs = captureLogs();
    Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host: api.telegram.org for https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/getMe'));

    try {
        app(TelegramClient::class)->getMe(CLIENT_TEST_TOKEN);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBeNull()
            ->and($e->isTokenRejected())->toBeFalse()
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)
            ->and((string) $e)->not->toContain('api.telegram.org');
    }

    foreach ($logs as $log) {
        expect($log->message)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
});

it('treats a 404 as a rejected token', function () {
    Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 404, 'description' => 'Not Found'], 404)]);

    try {
        app(TelegramClient::class)->getMe('not-a-token');
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->isTokenRejected())->toBeTrue();
    }
});

it('treats a body without ok as a failure', function () {
    Http::fake(['*' => Http::response('<html>bad gateway</html>', 200)]);

    app(TelegramClient::class)->getMe(CLIENT_TEST_TOKEN);
})->throws(TelegramApiException::class);

it('turns a RequestException into a sanitized exception', function () {
    $logs = captureLogs();
    $url = 'https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/getMe';
    Http::fake(fn () => throw new RequestException(
        new Response(new PsrResponse(502, [], "Bad gateway from {$url}")),
    ));

    try {
        app(TelegramClient::class)->getMe(CLIENT_TEST_TOKEN);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBeNull()
            ->and($e->isTokenRejected())->toBeFalse()
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)
            ->and((string) $e)->not->toContain('api.telegram.org');
    }

    foreach ($logs as $log) {
        expect($log->message)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org')
            ->and(json_encode($log->context))->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
});

it('asks for the updates after the offset with a long-polling timeout', function () {
    fakeTelegram(['getUpdates' => 'getUpdates.two_updates']);

    $updates = app(TelegramClient::class)->getUpdates(CLIENT_TEST_TOKEN, 900000001, 25);

    expect($updates)->toHaveCount(2)
        ->and($updates[0]['update_id'])->toBe(900000001);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/getUpdates'
        && $request['offset'] === 900000001
        && $request['timeout'] === 25
        && $request['allowed_updates'] === ['message', 'edited_message', 'my_chat_member', 'chat_member']);
});

it('omits the offset of getUpdates when there is none', function () {
    fakeTelegram(['getUpdates' => 'getUpdates.empty']);

    expect(app(TelegramClient::class)->getUpdates(CLIENT_TEST_TOKEN, null, 0))->toBe([]);
    Http::assertSent(fn (Request $request) => ! isset($request->data()['offset']) && $request['timeout'] === 0);
});

it('reports a 409 from getUpdates without the token', function () {
    fakeTelegram(['getUpdates' => 'getUpdates.conflict']);

    try {
        app(TelegramClient::class)->getUpdates(CLIENT_TEST_TOKEN, null, 0);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe(409)
            ->and($e->isTokenRejected())->toBeFalse()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN);
    }
});

it('sends a text and returns the id and the date of the sent message', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);

    $sent = app(TelegramClient::class)->sendMessage(CLIENT_TEST_TOKEN, 5550001, 'Bonjour', null, null);

    expect($sent)->toBe(['message_id' => 555, 'date' => 1797600000]);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/sendMessage'
        && $request->data() === ['chat_id' => 5550001, 'text' => 'Bonjour']);
});

it('adds the topic and the quote to sendMessage only when given', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);

    app(TelegramClient::class)->sendMessage(CLIENT_TEST_TOKEN, -1001234, 'Bonjour', 12, 42);
    app(TelegramClient::class)->sendMessage(CLIENT_TEST_TOKEN, -1001234, 'Bonjour', 12, null);

    expect(array_map(fn (array $pair): array => $pair[0]->data(), Http::recorded()->all()))->toBe([
        [
            'chat_id' => -1001234,
            'text' => 'Bonjour',
            'message_thread_id' => 12,
            'reply_parameters' => ['message_id' => 42, 'allow_sending_without_reply' => true],
        ],
        ['chat_id' => -1001234, 'text' => 'Bonjour', 'message_thread_id' => 12],
    ]);
});

it('reads retry_after from a 429 and classifies the refusals of sendMessage', function (string $fixture, ?int $code, ?int $retryAfter, array $flags) {
    fakeTelegram(['sendMessage' => $fixture]);

    try {
        app(TelegramClient::class)->sendMessage(CLIENT_TEST_TOKEN, 5550001, 'Bonjour', null, null);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe($code)
            ->and($e->retryAfter)->toBe($retryAfter)
            ->and([$e->isRateLimited(), $e->isTemporary(), $e->isUncertain()])->toBe($flags)
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('Bonjour');
    }
})->with([
    'too many requests' => ['sendMessage.too_many_requests', 429, 7, [true, false, false]],
    'server error' => ['sendMessage.server_error', 500, null, [false, true, false]],
    'blocked' => ['sendMessage.blocked', 403, null, [false, false, false]],
    'bad request' => ['sendMessage.bad_request', 400, null, [false, false, false]],
    'ok without a message' => ['sendMessage.ok_without_result', null, null, [false, false, true]],
]);

it('tells a connection that never opened from one that may have reached Telegram', function (string $message, bool $notSent) {
    Http::fake(fn () => throw new ConnectionException($message.' for https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/sendMessage'));

    try {
        app(TelegramClient::class)->sendMessage(CLIENT_TEST_TOKEN, 5550001, 'Bonjour', null, null);
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBeNull()
            ->and($e->description)->toBe('connection failed')
            ->and($e->notSent)->toBe($notSent)
            ->and($e->isTemporary())->toBe($notSent)
            ->and($e->isUncertain())->toBe(! $notSent)
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
})->with([
    'host not resolved' => ['cURL error 6: Could not resolve host: api.telegram.org', true],
    'connection refused' => ['cURL error 7: Failed to connect to api.telegram.org port 443', true],
    'connect timeout' => ['cURL error 28: Connection timed out after 5001 milliseconds', true],
    'resolve timeout' => ['cURL error 28: Resolving timed out after 5000 milliseconds', true],
    'read timeout' => ['cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received', false],
    'reset' => ['cURL error 56: Recv failure: Connection reset by peer', false],
    'ssl' => ['cURL error 35: SSL connect error', false],
]);
