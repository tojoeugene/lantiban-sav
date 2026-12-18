<?php

use Symfony\Component\Finder\Finder;

// INV-2 : seul `SendPendingMessages` nomme la file `telegram-outbound`, et seuls
// `ReplyToConversation` et `RetryReply` lancent ce job. Une note interne n'a
// donc aucun chemin vers Telegram.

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

it('dispatches SendPendingMessages only from ReplyToConversation and RetryReply', function () {
    // Un usage réel : import, `SendPendingMessages::…` ou `new SendPendingMessages`.
    $users = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => str_contains($source, 'Telegram\\SendPendingMessages;') || str_contains($source, 'SendPendingMessages::') || str_contains($source, 'new SendPendingMessages'),
    ));
    sort($users);

    expect($users)->toBe([
        'app/Domain/Messages/Actions/ReplyToConversation.php',
        'app/Domain/Messages/Actions/RetryReply.php',
    ]);
});

it('reads only outgoing replies in the send action', function () {
    $source = appSources()['app/Domain/Messages/Actions/SendNextReply.php'];

    expect($source)->toContain("where('direction', MessageDirection::Outgoing)")
        ->not->toContain('MessageDirection::Internal');
});
