<?php

use App\Domain\Conversations\Events\ConversationClosed;
use App\Domain\Conversations\Events\ConversationPriorityChanged;
use App\Domain\Conversations\Events\ConversationReopened;
use App\Domain\Messages\Events\NoteAdded;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Symfony\Component\Finder\Finder;

// INV-2 : seul `SendPendingMessages` nomme la file `telegram-outbound`, et seuls
// `ReplyToConversation`, `RetryReply` et la reprise du travail perdu (Q82)
// lancent ce job ; la reprise ne lit que les réponses sortantes. Une note
// interne n'a donc aucun chemin vers Telegram.

/**
 * @return array<string, string> chemin relatif => contenu
 */
function appSources(): array
{
    $root = dirname(__DIR__, 2);
    $sources = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        $sources[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
    }

    return $sources;
}

it('names the telegram-outbound queue only in SendPendingMessages', function () {
    $offenders = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => str_contains($source, 'telegram-outbound'),
    ));

    expect($offenders)->toBe(['app/Jobs/Telegram/SendPendingMessages.php']);
});

it('dispatches SendPendingMessages only from ReplyToConversation, RetryReply and the recovery sweep', function () {
    // Un usage réel : import, `SendPendingMessages::…` ou `new SendPendingMessages`.
    $users = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => str_contains($source, 'Telegram\\SendPendingMessages;') || str_contains($source, 'SendPendingMessages::') || str_contains($source, 'new SendPendingMessages'),
    ));
    sort($users);

    expect($users)->toBe([
        'app/Console/Commands/RequeueLostWorkCommand.php',
        'app/Domain/Messages/Actions/ReplyToConversation.php',
        'app/Domain/Messages/Actions/RetryReply.php',
    ]);
});

it('reads only outgoing replies in the recovery sweep, which neither calls Telegram nor writes', function () {
    $source = appSources()['app/Console/Commands/RequeueLostWorkCommand.php'];

    expect($source)->toContain("where('direction', MessageDirection::Outgoing)")
        ->not->toContain('MessageDirection::Internal')
        ->not->toContain('TelegramClient')
        ->not->toContain('->update(')
        ->not->toContain('->save(')
        ->not->toContain('dispatchFor')
        ->not->toContain('dispatchSync');
});

it('reads only outgoing replies in the send action', function () {
    $source = appSources()['app/Domain/Messages/Actions/SendNextReply.php'];

    expect($source)->toContain("where('direction', MessageDirection::Outgoing)")
        ->not->toContain('MessageDirection::Internal');
});

it('gives AddInternalNote no path to Telegram or the queue', function () {
    $source = appSources()['app/Domain/Messages/Actions/AddInternalNote.php'];

    expect($source)->toContain('MessageDirection::Internal')
        ->not->toContain('SendPendingMessages')
        ->not->toContain('TelegramClient')
        ->not->toContain('Facades\\Http')
        ->not->toContain('Facades\\Queue')
        ->not->toContain('telegram-outbound');
});

it('dispatches the note, close, reopen and priority events after commit', function () {
    foreach ([
        NoteAdded::class,
        ConversationClosed::class,
        ConversationReopened::class,
        ConversationPriorityChanged::class,
    ] as $event) {
        expect(class_implements($event))->toContain(ShouldDispatchAfterCommit::class);
    }
});
