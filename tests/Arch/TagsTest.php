<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Models\Ticket;

// Le module des tags ne connaît aucun des éléments qu'il classe (arch spine),
// et n'a aucun chemin vers Telegram, la file ni le temps réel (INV-2, Q63 §7).

/**
 * @return array<string, string> chemin relatif => contenu des fichiers du module
 */
function tagSources(): array
{
    return array_filter(
        appSources(),
        fn (string $path): bool => str_starts_with($path, 'app/Domain/Tags/'),
        ARRAY_FILTER_USE_KEY,
    );
}

it('names taggables in app/ only under app/Domain/Tags', function () {
    $offenders = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Domain/Tags/') && str_contains($source, 'taggables'),
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($offenders)->toBe([]);
});

it('imports no conversation, ticket, customer, Telegram or queue class in the tags module', function () {
    expect(tagSources())->not->toBe([]);

    foreach (tagSources() as $path => $source) {
        foreach ([
            'App\\Domain\\Conversations', 'App\\Domain\\Tickets', 'App\\Domain\\Customers', 'App\\Domain\\Telegram',
            'App\\Domain\\Messages', 'App\\Domain\\Realtime', 'App\\Domain\\Notifications', 'App\\Jobs',
            'Facades\\Queue', 'Facades\\Http', 'ShouldQueue', 'ShouldBroadcast', '::dispatch(', 'RoleName',
        ] as $forbidden) {
            expect($source)->not->toContain($forbidden, "{$path} names {$forbidden}");
        }
    }
});

it('gives no element a relation to tags, which would make conversations and Telegram depend on them', function (string $model) {
    expect(method_exists($model, 'tags'))->toBeFalse();
})->with([Conversation::class, Ticket::class, Customer::class, TelegramParticipant::class]);

it('offers « Tags » in the navigation only with tags.manage (E05-REQ-36)', function () {
    $sidebar = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/AppSidebar.vue');

    expect($sidebar)->toMatch('/href: adminTags\(\),\s+icon: Tag,\s+permission: Permission\.TagsManage,/');
});
