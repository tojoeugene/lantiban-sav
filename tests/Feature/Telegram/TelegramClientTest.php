<?php

use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

const CLIENT_TEST_TOKEN = '7000000001:TEST-client-token-value';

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

it('returns the download path and size of a file', function () {
    fakeTelegram(['getFile' => 'getFile.pixel']);

    $file = app(TelegramClient::class)->getFile(CLIENT_TEST_TOKEN, 'PHOTO-FILE-L');

    expect($file)->toBe(['file_path' => 'photos/file_1.jpg', 'file_size' => 70]);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/getFile'
        && $request['file_id'] === 'PHOTO-FILE-L');
});

it('rejects a getFile answer without a safe file path', function (mixed $path) {
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['file_id' => 'F', 'file_path' => $path]])]);

    expect(fn () => app(TelegramClient::class)->getFile(CLIENT_TEST_TOKEN, 'F'))
        ->toThrow(TelegramApiException::class, 'Telegram getFile failed: invalid response');
})->with([
    'missing' => [null],
    'dot dot' => ['photos/../../etc/passwd'],
    'query string' => ['photos/file.jpg?x=1'],
    'scheme' => ['https://evil.example/x'],
    'not a string' => [42],
]);

it('streams a download into the target and counts the bytes', function () {
    fakeTelegramFile(['pixel.png']);
    $target = fopen('php://temp', 'w+b');

    $bytes = app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $target);

    rewind($target);
    expect($bytes)->toBe(70)
        ->and(stream_get_contents($target))->toBe(file_get_contents(base_path('tests/Fixtures/files/pixel.png')));
});

it('stops reading one byte past the limit', function () {
    Http::fake(['https://api.telegram.org/file/*' => Http::response(str_repeat('a', 5000))]);
    $target = fopen('php://temp', 'w+b');

    $bytes = app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $target);

    expect($bytes)->toBe(1001)
        ->and(ftell($target))->toBe(1001);
});

it('reads nothing when Content-Length is already over the limit', function () {
    Http::fake(['https://api.telegram.org/file/*' => Http::response('abc', 200, ['Content-Length' => '5000'])]);
    $target = fopen('php://temp', 'w+b');

    $bytes = app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $target);

    expect($bytes)->toBe(1001)
        ->and(ftell($target))->toBe(0);
});

it('reports a download error without the address or the token', function (int|string $failure, ?int $code, string $description) {
    Http::fake(['https://api.telegram.org/file/*' => is_int($failure)
        ? Http::response('error', $failure)
        : fn () => throw new ConnectionException('cURL error 6: https://api.telegram.org/file/bot'.CLIENT_TEST_TOKEN.'/photos/file_1.jpg')]);
    $logs = captureLogs();
    $target = fopen('php://temp', 'w+b');

    try {
        app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $target);
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe($code)
            ->and($e->description)->toBe($description)
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org')->not->toContain('photos/file_1');
        expect(json_encode($logs->getArrayCopy(), JSON_PARTIAL_OUTPUT_ON_ERROR))->not->toContain(CLIENT_TEST_TOKEN);

        return;
    }

    $this->fail('The download should have failed.');
})->with([
    'status 500' => [500, 500, 'download failed'],
    'status 404' => [404, 404, 'download failed'],
    'connection' => ['connection', null, 'connection failed'],
]);

it('gives up a download that runs past the wall-clock deadline', function () {
    $inner = Utils::streamFor(str_repeat('a', 4 * 1_048_576));
    // Chaque lecture « dure » 30 s sur l'horloge simulée : aucune attente réelle.
    $slow = FnStream::decorate($inner, ['read' => function (int $length) use ($inner): string {
        $this->travel(30)->seconds();

        return $inner->read($length);
    }]);
    Http::fake(['https://api.telegram.org/file/*' => fn () => Create::promiseFor(new PsrResponse(200, [], $slow))]);
    $target = fopen('php://temp', 'w+b');

    try {
        app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 20 * 1_048_576, $target);
    } catch (TelegramApiException $e) {
        expect($e->description)->toBe('timeout')
            ->and($e->errorCode)->toBeNull()
            ->and($e->getPrevious())->toBeNull()
            ->and(ftell($target))->toBeLessThan(4 * 1_048_576);

        return;
    }

    $this->fail('The download should have timed out.');
});

it('fails a download that cannot be fully written', function () {
    fakeTelegramFile(['pixel.png']);
    $readOnly = fopen('php://memory', 'rb');

    expect(fn () => app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $readOnly))
        ->toThrow(TelegramApiException::class);
});

it('hides the token when Guzzle itself throws an error that embeds the address', function () {
    $url = 'https://api.telegram.org/file/bot'.CLIENT_TEST_TOKEN.'/photos/file_1.jpg';
    Http::fake(['https://api.telegram.org/file/*' => fn () => throw new GuzzleHttp\Exception\RequestException(
        "Error creating resource: [url] {$url}",
        new GuzzleHttp\Psr7\Request('GET', $url),
    )]);
    $logs = captureLogs();
    $target = fopen('php://temp', 'w+b');

    try {
        app(TelegramClient::class)->downloadFile(CLIENT_TEST_TOKEN, 'photos/file_1.jpg', 1000, $target);
    } catch (TelegramApiException $e) {
        expect($e->description)->toBe('connection failed')
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->not->toContain(CLIENT_TEST_TOKEN)
            ->and($e->getTraceAsString())->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org')
            ->and(json_encode($logs->getArrayCopy(), JSON_PARTIAL_OUTPUT_ON_ERROR))->not->toContain(CLIENT_TEST_TOKEN);

        return;
    }

    $this->fail('The download should have failed.');
});

it('sends a document as multipart with flat fields and returns its file id', function () {
    $uploads = captureUploads();
    fakeTelegram(['sendDocument' => 'sendDocument.ok']);
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, 'PDF-BYTES');
    rewind($stream);

    $sent = app(TelegramClient::class)->sendDocument(CLIENT_TEST_TOKEN, -1001234, $stream, 'facture.pdf', 'Légende', 12, 42);

    expect($sent)->toBe(['message_id' => 558, 'date' => 1797600060, 'file_id' => 'OUT-DOC-1'])
        ->and($uploads)->toHaveCount(1)
        ->and($uploads[0]['method'])->toBe('sendDocument')
        ->and($uploads[0]['fields']['chat_id'])->toBe('-1001234')
        ->and($uploads[0]['fields']['caption'])->toBe('Légende')
        ->and($uploads[0]['fields']['message_thread_id'])->toBe('12')
        ->and($uploads[0]['fields']['disable_content_type_detection'])->toBe('true')
        ->and(json_decode($uploads[0]['fields']['reply_parameters'], true))->toBe(['message_id' => 42, 'allow_sending_without_reply' => true])
        ->and($uploads[0]['filename'])->toBe('facture.pdf')
        ->and($uploads[0]['body'])->toContain('PDF-BYTES');
});

it('sends a photo without the optional fields and keeps the largest size as file id', function () {
    $uploads = captureUploads();
    fakeTelegram(['sendPhoto' => 'sendPhoto.ok']);
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, 'PNG-BYTES');
    rewind($stream);

    $sent = app(TelegramClient::class)->sendPhoto(CLIENT_TEST_TOKEN, 5550001, $stream, 'pixel.png', '');

    expect($sent)->toBe(['message_id' => 557, 'date' => 1797600030, 'file_id' => 'OUT-PHOTO-L'])
        ->and($uploads[0]['fields'])->toBe(['chat_id' => '5550001']);
});

it('returns no file id when Telegram sends none back, and rejects an answer without a message', function () {
    Http::fake([
        '*/sendDocument' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 9, 'date' => 1797600000]])
            ->push(['ok' => true, 'result' => []]),
    ]);

    $first = app(TelegramClient::class)->sendDocument(CLIENT_TEST_TOKEN, 5550001, fopen('php://memory', 'r'), 'a.pdf');
    expect($first['file_id'])->toBeNull();

    expect(fn () => app(TelegramClient::class)->sendDocument(CLIENT_TEST_TOKEN, 5550001, fopen('php://memory', 'r'), 'a.pdf'))
        ->toThrow(fn (TelegramApiException $e) => $e->description === 'invalid response' && $e->isUncertain());
});

it('hides the address and the token when an upload fails in transport', function (Throwable $failure) {
    Http::fake(fn () => throw $failure);

    try {
        app(TelegramClient::class)->sendDocument(CLIENT_TEST_TOKEN, 5550001, fopen('php://memory', 'r'), 'a.pdf');
        $this->fail('TelegramApiException expected.');
    } catch (TelegramApiException $e) {
        expect($e->getPrevious())->toBeNull()
            ->and($e->isUncertain())->toBeTrue()
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
})->with([
    'connection' => [fn () => new ConnectionException('cURL error 28: Operation timed out for https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/sendDocument')],
    'other transport error' => [fn () => new RuntimeException('boom https://api.telegram.org/bot'.CLIENT_TEST_TOKEN.'/sendDocument')],
]);

it('turns a stray request into a LogicException without the address or the token', function () {
    // Aucune simulation : la garde `preventStrayRequests()` des tests refuse l'appel.
    try {
        app(TelegramClient::class)->sendDocument(CLIENT_TEST_TOKEN, 5550001, fopen('php://memory', 'r'), 'a.pdf');
        $this->fail('LogicException expected.');
    } catch (LogicException $e) {
        expect($e)->not->toBeInstanceOf(TelegramApiException::class)
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->toBe('Stray Telegram request')
            ->and((string) $e)->not->toContain(CLIENT_TEST_TOKEN)->not->toContain('api.telegram.org');
    }
});

it('sends the entities with a text and as a JSON string with a file, and no key when there is none', function () {
    $entities = [['type' => 'text_mention', 'offset' => 0, 'length' => 5, 'user' => ['id' => 810002, 'is_bot' => false, 'first_name' => 'Andry']]];
    $uploads = captureUploads();
    fakeTelegram(['sendMessage' => 'sendMessage.ok', 'sendPhoto' => 'sendPhoto.ok', 'sendDocument' => 'sendDocument.ok']);
    $client = app(TelegramClient::class);

    $client->sendMessage(CLIENT_TEST_TOKEN, -1001234, 'Andry', null, null, $entities);
    $client->sendPhoto(CLIENT_TEST_TOKEN, -1001234, fopen('php://memory', 'r'), 'a.png', 'Andry', null, null, $entities);
    $client->sendDocument(CLIENT_TEST_TOKEN, -1001234, fopen('php://memory', 'r'), 'a.pdf', null, null, null, $entities);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
        && $request->data() === ['chat_id' => -1001234, 'text' => 'Andry', 'entities' => $entities]);
    expect(json_decode($uploads[0]['fields']['caption_entities'], true))->toBe($entities)
        ->and($uploads[1]['fields'])->not->toHaveKey('caption_entities');
});
