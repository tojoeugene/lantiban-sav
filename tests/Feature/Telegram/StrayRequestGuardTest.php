<?php

use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

it('throws on an HTTP request that no fake matches', function () {
    Http::post('https://api.telegram.org/bot0:NOT-A-REAL-TOKEN/getMe');
})->throws(StrayRequestException::class);

it('throws on a Telegram method that the fake does not list', function () {
    fakeTelegram(['getMe' => 'getMe.ok']);

    Http::post('https://api.telegram.org/bot0:NOT-A-REAL-TOKEN/setWebhook');
})->throws(StrayRequestException::class);
