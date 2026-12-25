<?php

use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Events\NotificationCreated;
use App\Domain\Notifications\NotifyConcernedUsers;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Jobs\Notifications\CreateUserNotification;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Events\Dispatcher;

// INV-1, INV-4, AD-4 : les notifications naissent d'un seul abonné, s'écrivent
// par une seule action et ne portent que des identifiants.

/**
 * @return array<string, string> chemin relatif => contenu des fichiers des notifications
 */
function notificationSources(): array
{
    return array_filter(
        appSources(),
        fn (string $path): bool => str_starts_with($path, 'app/Domain/Notifications/')
            || str_starts_with($path, 'app/Jobs/Notifications/')
            || str_starts_with($path, 'app/Http/Presenters/Notifications/')
            || $path === 'app/Http/Controllers/NotificationController.php',
        ARRAY_FILTER_USE_KEY,
    );
}

it('decides from permissions and perimeter, without role names (INV-1)', function () {
    expect(notificationSources())->not->toBe([]);

    foreach (notificationSources() as $path => $source) {
        expect($source)->not->toContain('RoleName', $path);
    }
});

it('scopes every notification query of the HTTP layer to the signed-in user (INV-1)', function () {
    foreach (appSources() as $path => $source) {
        if (str_starts_with($path, 'app/Http/')) {
            expect(preg_match_all('/Notification::query\(\)(?!\s*->ownedBy\()/', $source))->toBe(0, $path);
        }
    }
});

it('types the job and the event with ids and enum values only (INV-4)', function (string $class) {
    foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
        $type = $parameter->getType();

        expect($type)->toBeInstanceOf(ReflectionNamedType::class)
            ->and(in_array($type->getName(), ['int', 'string', 'array', NotificationType::class], true))->toBeTrue("{$class}::\${$parameter->getName()}");
    }
})->with([CreateUserNotification::class, NotificationCreated::class]);

it('creates notifications from one subscriber and inserts them in one action (AD-4)', function () {
    $dispatching = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => $path !== 'app/Jobs/Notifications/CreateUserNotification.php'
            && preg_match('/\bCreateUserNotification\b/', $source) === 1,
        ARRAY_FILTER_USE_BOTH,
    ));
    $inserting = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => preg_match('/new Notification\(|Notification::(query\(\)\s*->\s*)?(create|createOrFirst|firstOrCreate|forceCreate|insert|insertOrIgnore|updateOrCreate|upsert)\(|table\([\'"]notifications[\'"]\)/', $source) === 1,
    ));
    $events = array_keys((new NotifyConcernedUsers)->subscribe(new Dispatcher));

    expect($dispatching)->toBe(['app/Domain/Notifications/NotifyConcernedUsers.php'])
        ->and($inserting)->toBe(['app/Domain/Notifications/Actions/CreateNotification.php'])
        ->and($events)->toBe([ConversationAssigned::class, TicketAssigned::class, TicketCreated::class, TicketStatusChanged::class, ColleaguesMentioned::class])
        ->and(class_implements(NotificationCreated::class))->toContain(ShouldDispatchAfterCommit::class);
});

it("never uses Laravel's polymorphic notifications", function () {
    foreach (appSources() as $path => $source) {
        expect(preg_match('/Notifiable|->notify\(|Illuminate\\\\Notifications/', $source))->toBe(0, $path);
    }
});

it('announces unread notifications otherwise than by colour or weight (E05-REQ-17)', function () {
    $components = dirname(__DIR__, 2).'/resources/js/components/notifications';

    expect((string) file_get_contents($components.'/NotificationBell.vue'))->toContain('<span class="sr-only">non lues</span>')
        ->and((string) file_get_contents($components.'/NotificationRow.vue'))->toContain('Non lue :');
});

it('never carries a ticket draft over to the ticket opened from a notification', function () {
    $js = dirname(__DIR__, 2).'/resources/js';
    $show = (string) file_get_contents($js.'/pages/tickets/Show.vue');

    expect((string) file_get_contents($js.'/components/notifications/NotificationRow.vue'))->toContain('preserveState: false')
        ->and($show)->toMatch('/<TicketComments\b[^>]*:key="ticket\.id"/')
        ->and($show)->toMatch('/<EditTicketDialog\b[^>]*:key="ticket\.id"/');
});

it('moves the focus to the title once « Tout marquer comme lu » has removed its button', function (string $file, string $title) {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/'.$file))
        ->toContain("ref=\"{$title}\"")
        ->toContain('tabindex="-1"')
        ->toContain("nextTick(() => {$title}.value?.focus())");
})->with([
    'bell' => ['components/notifications/NotificationBell.vue', 'title'],
    'page' => ['pages/notifications/Index.vue', 'heading'],
]);
