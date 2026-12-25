<?php

// Les réponses prédéfinies ne sont que des textes (F16) : ni historique, ni
// diffusion, ni job, ni chemin vers une conversation, un message ou Telegram.

/**
 * @return array<string, string> chemin relatif => contenu des fichiers du module
 */
function cannedResponseSources(): array
{
    return array_filter(
        appSources(),
        fn (string $path): bool => str_starts_with($path, 'app/Domain/CannedResponses/'),
        ARRAY_FILTER_USE_KEY,
    );
}

it('imports no conversation, message, Telegram, history or queue class in the canned responses module', function () {
    expect(cannedResponseSources())->not->toBe([]);

    foreach (cannedResponseSources() as $path => $source) {
        foreach ([
            'App\\Domain\\Conversations', 'App\\Domain\\Messages', 'App\\Domain\\Tickets', 'App\\Domain\\Telegram',
            'App\\Domain\\Activity', 'App\\Domain\\Realtime', 'App\\Domain\\Notifications', 'App\\Jobs',
            'Facades\\Queue', 'Facades\\Http', 'ShouldQueue', 'ShouldBroadcast', '::dispatch(', 'RoleName',
        ] as $forbidden) {
            expect($source)->not->toContain($forbidden, "{$path} names {$forbidden}");
        }
    }
});

it('offers « Réponses prédéfinies » in the navigation only with canned_responses.manage (E05-REQ-44)', function () {
    $sidebar = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/AppSidebar.vue');

    expect($sidebar)->toMatch('/href: adminCannedResponses\(\),\s+icon: TextAlignStart,\s+permission: Permission\.CannedResponsesManage,/');
});

it('offers the composer menu on the reply tab only, never on a note (E05-REQ-45)', function () {
    $composer = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/conversations/ReplyComposer.vue');
    $notePanel = substr($composer, (int) strpos($composer, 'id="composer-panel-note"'));

    expect(substr_count($composer, '<CannedResponseMenu'))->toBe(1)
        ->and($composer)->toMatch('/<CannedResponseMenu\s+v-if="mode === \'reply\' && canUseCanned"/')
        ->and($notePanel)->not->toContain('CannedResponse');
});
