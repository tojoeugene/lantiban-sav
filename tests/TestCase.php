<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // INV-6, E02-REQ-18 : une requête HTTP non simulée fait échouer le test.
        Http::preventStrayRequests();

        // Le rendu côté serveur d'Inertia appelle un serveur Node par HTTP : il n'existe pas
        // dans les tests et ses pages se rendent côté client.
        config(['inertia.ssr.enabled' => false]);
    }
}
