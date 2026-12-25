<?php

use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Realtime\BroadcastRealtimeEvents;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Events\Dispatcher;
use Symfony\Component\Finder\Finder;

// INV-2 : une mention interne n'a aucun chemin vers Telegram ni vers la file
// d'envoi. INV-1 : permission et périmètre. INV-4 : des identifiants seulement.

/**
 * @return array<string, string> chemin relatif => contenu des fichiers du module
 */
function mentionSources(): array
{
    return array_filter(
        appSources(),
        fn (string $path): bool => str_starts_with($path, 'app/Domain/Mentions/'),
        ARRAY_FILTER_USE_KEY,
    );
}

it('gives the mentions module no path to Telegram or the queue (INV-2)', function () {
    expect(mentionSources())->not->toBe([]);

    foreach (mentionSources() as $path => $source) {
        foreach (['SendPendingMessages', 'TelegramClient', 'Facades\\Http', 'Facades\\Queue', 'telegram-outbound'] as $forbidden) {
            expect($source)->not->toContain($forbidden, "{$path} names {$forbidden}");
        }
    }

    expect(stripos(appSources()['app/Domain/Messages/Actions/SendNextReply.php'], 'mention'))->toBeFalse();
});

it('imports neither conversations nor tickets, and compares no role name (arch spine, INV-1)', function () {
    foreach (mentionSources() as $path => $source) {
        expect($source)->not->toContain('App\\Domain\\Conversations', $path)
            ->and($source)->not->toContain('App\\Domain\\Tickets', $path)
            ->and($source)->not->toContain('RoleName', $path)
            ->and($source)->not->toContain('visibleTo(', $path);
    }

    expect(mentionSources()['app/Domain/Mentions/Queries/MentionableColleagues.php'])->toContain("->can('view'");
});

it('publishes ids only, after commit, and never broadcasts the event (INV-4, Q74)', function () {
    $types = [];

    foreach ((new ReflectionClass(ColleaguesMentioned::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
        $types[$parameter->getName()] = (string) $parameter->getType();
    }

    expect($types)->toBe(['conversationId' => '?int', 'ticketId' => '?int', 'byUserId' => 'int', 'userIds' => 'array'])
        ->and(class_implements(ColleaguesMentioned::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys((new BroadcastRealtimeEvents)->subscribe(new Dispatcher)))->not->toContain(ColleaguesMentioned::class);
});

it('interprets no text as HTML in any component (E05-REQ-25)', function () {
    $checked = 0;

    foreach (Finder::create()->files()->name('*.vue')->in(dirname(__DIR__, 2).'/resources/js') as $file) {
        expect((string) file_get_contents($file->getPathname()))->not->toContain('v-html', $file->getFilename());
        $checked++;
    }

    expect($checked)->toBeGreaterThan(10);
});

it('keeps the menu and the recorded mentions out of the reply tab (Never, 5.6)', function () {
    $composer = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/conversations/ReplyComposer.vue');

    expect(preg_match_all('/<MentionTextarea\b/', $composer))->toBe(1)
        ->and($composer)->toContain('v-model:mentions="noteForm.mentions"')
        ->and($composer)->not->toContain('replyForm.mentions');
});
