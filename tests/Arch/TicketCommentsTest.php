<?php

use App\Domain\Realtime\BroadcastRealtimeEvents;
use App\Domain\Tickets\Events\TicketCommentAdded;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Events\Dispatcher;
use Symfony\Component\Finder\Finder;

// INV-2 : un commentaire de ticket n'a aucun chemin vers Telegram ni vers la
// file `telegram-outbound`. INV-1 : permission et périmètre, jamais un rôle.

/**
 * @return array<string, string> chemin relatif => contenu
 */
function commentSources(): array
{
    $root = dirname(__DIR__, 2);
    $sources = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        $sources[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
    }

    return $sources;
}

it('gives the comment code no path to Telegram or the outbound queue (INV-2)', function () {
    $sources = commentSources();
    // Tout fichier qui nomme un commentaire ou son événement, pas seulement les quatre principaux.
    $files = array_keys(array_filter($sources, fn (string $source): bool => preg_match('/TicketComment|ticket_comments/', $source) === 1));

    expect($files)->toContain(
        'app/Domain/Tickets/Actions/AddTicketComment.php',
        'app/Http/Controllers/TicketCommentController.php',
        'app/Http/Requests/Tickets/StoreTicketCommentRequest.php',
        'app/Domain/Tickets/Models/TicketComment.php',
        'app/Domain/Tickets/Queries/TicketComments.php',
        'app/Http/Presenters/Tickets/TicketCommentPresenter.php',
        'app/Domain/Tickets/Events/TicketCommentAdded.php',
        'app/Http/Controllers/TicketController.php',
    );

    foreach ($files as $file) {
        foreach (['SendPendingMessages', 'TelegramClient', 'Facades\\Http', 'Facades\\Queue', 'telegram-outbound', 'MessageDirection', 'Models\\Message'] as $forbidden) {
            // Le modèle Ticket lie des messages (R31) : seule exception, pour `Models\Message`.
            if ($file === 'app/Domain/Tickets/Models/Ticket.php' && $forbidden === 'Models\\Message') {
                continue;
            }

            expect($sources[$file])->not->toContain($forbidden, "{$file} names {$forbidden}");
        }
    }
});

it('names TicketComment and ticket_comments only in the tickets domain, the policies and four HTTP files (INV-2)', function () {
    $allowed = [
        'app/Http/Controllers/TicketCommentController.php',
        'app/Http/Controllers/TicketController.php',
        'app/Http/Presenters/Tickets/TicketCommentPresenter.php',
        'app/Http/Requests/Tickets/StoreTicketCommentRequest.php',
    ];
    $offenders = array_keys(array_filter(
        commentSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Domain/Tickets/')
            && ! str_starts_with($path, 'app/Policies/')
            && ! in_array($path, $allowed, true)
            && preg_match('/\bTicketComment\b|ticket_comments/', $source) === 1,
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($offenders)->toBe([]);
});

it('never lets messages, Telegram, realtime or jobs name a ticket comment (INV-2)', function () {
    $offenders = [];

    foreach (commentSources() as $path => $source) {
        foreach (['app/Domain/Messages/', 'app/Domain/Telegram/', 'app/Domain/Realtime/', 'app/Jobs/'] as $prefix) {
            if (str_starts_with($path, $prefix) && preg_match('/\bTicketComment\b|ticket_comments|->comments\b/', $source) === 1) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('creates ticket_comments with no message, direction or send column (INV-2)', function () {
    $migration = (string) file_get_contents(dirname(__DIR__, 2).'/database/migrations/2026_12_25_000000_create_ticket_comments_table.php');

    $from = (int) stripos($migration, 'Schema::create');
    $table = strtolower(substr($migration, $from, (int) stripos($migration, 'ALTER TABLE') - $from));

    foreach (['direction', 'send_status', 'telegram', 'message_id', 'attachment'] as $forbidden) {
        expect($table)->not->toContain($forbidden);
    }
});

it('dispatches TicketCommentAdded after commit with ids only, and does not broadcast it (Q53 §6, Q58 §6)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);
    $parameters = array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getName(),
        (new ReflectionClass(TicketCommentAdded::class))->getConstructor()?->getParameters() ?? [],
    );

    expect(class_implements(TicketCommentAdded::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys($listened))->not->toContain(TicketCommentAdded::class)
        ->and($parameters)->toBe(['ticketId', 'commentId']);
});

it('keeps comments behind permission and perimeter, without role names (INV-1)', function () {
    $policy = (string) file_get_contents(dirname(__DIR__, 2).'/app/Policies/TicketPolicy.php');

    expect($policy)->toContain('Permission::TicketsComment')
        ->and($policy)->toContain('visibleTo(')
        ->and($policy)->not->toContain('RoleName');

    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/routes/web.php');
    $start = (int) strpos($routes, "'can:tickets.comment'");
    $block = substr($routes, $start, (int) strpos($routes, '});', $start) - $start);

    expect($routes)->toContain('can:tickets.view')
        ->and($block)->toContain("post('/tickets/{ticket}/commentaires'")
        ->and($block)->not->toContain('put(')
        ->and($block)->not->toContain('delete(');
});

it('keeps the comments section read-only, in plain text and with one route (E04-REQ-56)', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/tickets/TicketComments.vue');
    preg_match_all("/from '@\\/routes[^']*'/", $source, $routes);

    expect($source)->not->toContain('v-html')
        ->and($source)->not->toContain('Modifier')
        ->and($source)->not->toContain('Supprimer')
        ->and($routes[0])->toBe(["from '@/routes/tickets/comments'"])
        ->and($source)->toContain('import { store }');
});
