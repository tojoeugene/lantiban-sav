<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Le journal d'une erreur SQL ne cite ni la requête, ni ses valeurs, ni
// l'exception (E06-REQ-19, INV-4).
const DB_LOG_TEXT = 'Texte confidentiel 4471';

/**
 * Erreur SQL réelle, dont le message cite la valeur liée. La transaction
 * imbriquée garde celle du test utilisable.
 */
function failingQuery(): void
{
    DB::transaction(fn () => DB::select('select ?::bigint', [DB_LOG_TEXT]));
}

it('reports a database error as its class, SQLSTATE and place only', function () {
    $error = null;
    try {
        failingQuery();
    } catch (QueryException $e) {
        $error = $e;
    }
    // Sans le filtre, ce message partirait dans le journal.
    expect($error?->getMessage())->toContain(DB_LOG_TEXT);
    $logged = captureLogs();

    report($error);

    expect($logged)->toHaveCount(1)
        ->and($logged[0]->level)->toBe('error')
        ->and($logged[0]->message)->toBe('Database error')
        ->and(array_keys($logged[0]->context))->toBe(['exception', 'sqlstate', 'file', 'line'])
        ->and($logged[0]->context['exception'])->toBe(QueryException::class)
        ->and($logged[0]->context['sqlstate'])->toBe('22P02')
        ->and($logged[0]->context['file'])->toBe(__FILE__)
        ->and($logged[0]->context['line'])->toBeInt()
        ->and(json_encode($logged[0]->context))->not->toContain('4471')->not->toContain('select');
});

it('logs the same way when a request fails on the database, and answers without details', function () {
    config(['app.debug' => false]);
    Route::get('/test-database-error', fn () => failingQuery());
    $logged = captureLogs();

    $response = $this->get('/test-database-error');

    $response->assertStatus(500);
    expect($response->getContent())->not->toContain('4471')
        ->and($logged)->toHaveCount(1)
        ->and($logged[0]->message)->toBe('Database error')
        ->and(json_encode($logged[0]->context))->not->toContain('4471');
});

it('filters a raw PDO error too', function () {
    $logged = captureLogs();

    report(new PDOException('SQLSTATE[23505]: DETAIL: Key (content)=('.DB_LOG_TEXT.') already exists.'));

    expect($logged)->toHaveCount(1)
        ->and($logged[0]->message)->toBe('Database error')
        ->and(json_encode($logged[0]->context))->not->toContain('4471');
});
