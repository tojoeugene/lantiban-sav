<?php

use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Tickets\Enums\TicketStatus;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Facades\DB;

/*
 * Cloche et page (E05-REQ-17, Q62, Q72) : phrases construites à l'affichage,
 * accès recalculé à chaque fois.
 */

beforeEach(fn () => resetTicketNumbers());

const HIDDEN_TEXT = "Cet élément n'est plus accessible.";

/**
 * Lignes de la cloche, par un rechargement partiel du tableau de bord.
 *
 * @return list<array<string, mixed>>
 */
function bellRows(): array
{
    return reloadBell(route('dashboard'), 'Dashboard')->assertOk()->json('props.notificationBell');
}

/**
 * @return list<array<string, mixed>>
 */
function pageRows(): array
{
    return inertiaGet(route('notifications.index'))->assertOk()->json('props.notifications.data');
}

it('says each of the five notifications in French with its detail (Q72)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $conversation = $data['conversations']['F'];
    $conversation->chat->forceFill(['type' => 'supergroup', 'title' => 'Boutique'])->save();
    $conversation->forceFill(['telegram_message_thread_id' => 12, 'topic_name' => 'Livraisons'])->save();
    $ticket = $data['tickets']['T'];
    $ticket->forceFill(['title' => 'Compte pub suspendu'])->save();

    $rows = [
        [NotificationType::ConversationAssigned, ['conversation_id' => $conversation->id], 'Sophie Superviseur vous a affecté la conversation Boutique', '# Livraisons'],
        [NotificationType::ConversationUnassigned, ['conversation_id' => $conversation->id], 'Sophie Superviseur vous a retiré la conversation Boutique', '# Livraisons'],
        [NotificationType::TicketAssigned, ['ticket_id' => $ticket->id], "Sophie Superviseur vous a affecté le ticket {$ticket->ticket_number}", 'Compte pub suspendu'],
        [NotificationType::TicketUnassigned, ['ticket_id' => $ticket->id], "Sophie Superviseur vous a retiré le ticket {$ticket->ticket_number}", 'Compte pub suspendu'],
        [NotificationType::TicketStatusChanged, ['ticket_id' => $ticket->id, 'from' => 'pending', 'to' => 'resolved'], "Sophie Superviseur a changé le statut du ticket {$ticket->ticket_number} de En attente à Résolu", 'Compte pub suspendu'],
    ];

    foreach ($rows as [$type, $ids]) {
        Notification::factory()->create(['user_id' => $fanja->id, 'type' => $type->value, 'data' => [...$ids, 'by_user_id' => $sophie->id]]);
    }

    $this->actingAs($fanja);
    $shown = array_reverse(pageRows());

    expect(array_column($shown, 'text'))->toBe(array_column($rows, 2))
        ->and(array_column($shown, 'detail'))->toBe(array_column($rows, 3))
        ->and(array_column($shown, 'canOpen'))->toBe([true, true, true, true, true])
        ->and(array_keys($shown[0]))->toBe(['id', 'text', 'detail', 'at', 'unread', 'canOpen']);
});

it('shows the ten newest in the bell, the unread ones flagged, and the dot (E05-REQ-17)', function () {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    $ticket = $data['tickets']['T'];
    $rows = collect(range(1, 12))->map(fn (int $i) => Notification::factory()->create([
        'user_id' => $hery->id,
        'data' => ['ticket_id' => $ticket->id, 'by_user_id' => $data['users']['admin']->id],
        'read_at' => $i <= 9 ? now() : null,
    ]));
    $this->actingAs($hery);

    $bell = reloadBell(route('dashboard'), 'Dashboard')->assertOk();

    expect(array_column($bell->json('props.notificationBell'), 'id'))->toBe($rows->pluck('id')->reverse()->take(10)->values()->all())
        ->and(array_column($bell->json('props.notificationBell'), 'unread'))->toBe([true, true, true, false, false, false, false, false, false, false]);
    $bell->assertJsonPath('props.navigation.hasUnreadNotifications', true);
});

it('pages 50 at a time, newest first, and corrects an impossible page (E05-REQ-17)', function () {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    Notification::factory()->count(51)->create(['user_id' => $hery->id]);
    $ids = Notification::query()->orderByDesc('id')->pluck('id')->all();
    $this->actingAs($hery);

    $first = inertiaGet(route('notifications.index'))->assertOk();
    $second = inertiaGet(route('notifications.index', ['page' => 2]))->assertOk();

    expect(array_column($first->json('props.notifications.data'), 'id'))->toBe(array_slice($ids, 0, 50))
        ->and(array_column($second->json('props.notifications.data'), 'id'))->toBe([$ids[50]])
        ->and($first->json('props.notifications.pagination.lastPage'))->toBe(2);

    $this->get(route('notifications.index', ['page' => 9]))->assertRedirect(route('notifications.index', ['page' => 2]));
    inertiaGet(route('notifications.index').'?page=abc')->assertOk()->assertJsonPath('props.notifications.pagination.currentPage', 1);
});

it('shows nothing and no dot without any notification (E05-REQ-17)', function () {
    $data = assignmentTickets();
    Notification::factory()->create(['user_id' => $data['users']['admin']->id]);
    $this->actingAs($data['users']['agent']);

    inertiaGet(route('notifications.index'))->assertOk()
        ->assertJsonPath('component', 'notifications/Index')
        ->assertJsonPath('props.notifications.data', [])
        ->assertJsonPath('props.navigation.hasUnreadNotifications', false);

    expect(bellRows())->toBe([]);

    foreach (['pages/notifications/Index.vue', 'components/notifications/NotificationBell.vue'] as $file) {
        expect((string) file_get_contents(resource_path('js/'.$file)))->toContain('Aucune notification.');
    }
});

it('stores ids and enum values only, for every type (E05-REQ-17)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    $support = $data['teams']['Support'];
    $this->actingAs($sophie);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $support->id, 'assigned_user_id' => $fanja->id]);
    putAssignment($data['conversations']['C'], ['team_id' => $support->id, 'assigned_user_id' => $fanja->id]);
    $this->actingAs($hery);
    $this->put(route('tickets.status.update', $data['tickets']['T']), ['status' => TicketStatus::Resolved->value]);
    storeNote($data['conversations']['F'], ['content' => '@Fanja', 'mentions' => [mentionEntry($fanja, '@Fanja')]])->assertSessionHasNoErrors();
    storeTicketComment($data['tickets']['T'], ['body' => '@Fanja', 'mentions' => [mentionEntry($fanja, '@Fanja')]])->assertSessionHasNoErrors();

    $rows = Notification::query()->get();

    expect($rows->pluck('type')->unique()->sort()->values()->all())
        ->toBe(collect(NotificationType::cases())->map->value->sort()->values()->all());

    foreach ($rows as $row) {
        expect(array_diff(array_keys($row->data), ['conversation_id', 'ticket_id', 'by_user_id', 'from', 'to']))->toBe([]);

        foreach ($row->data as $key => $value) {
            in_array($key, ['from', 'to'], true)
                ? expect(TicketStatus::tryFrom($value))->not->toBeNull()
                : expect($value)->toBeInt();
        }
    }
});

it('shows nothing of an element that went out of reach, and all of it again when it returns (E05-REQ-17)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $support = $data['teams']['Support'];
    $logistique = $data['teams']['Logistique'];
    $ticket = $data['tickets']['F'];
    $ticket->forceFill(['title' => 'Titre Zarasecret', 'assigned_user_id' => $fanja->id])->save();
    $conversation = $data['conversations']['F'];
    TelegramParticipantFactory::new()->create(['telegram_user_id' => $conversation->chat->telegram_chat_id, 'first_name' => 'Nomsecret', 'last_name' => '']);
    $conversation->forceFill(['assigned_user_id' => $fanja->id])->save();

    Notification::factory()->create(['user_id' => $fanja->id, 'data' => ['ticket_id' => $ticket->id, 'by_user_id' => $sophie->id]]);
    Notification::factory()->create(['user_id' => $fanja->id, 'type' => 'ticket.status_changed', 'data' => ['ticket_id' => $ticket->id, 'by_user_id' => $sophie->id, 'from' => 'pending', 'to' => 'resolved']]);
    Notification::factory()->create(['user_id' => $fanja->id, 'type' => 'conversation.assigned', 'data' => ['conversation_id' => $conversation->id, 'by_user_id' => $sophie->id]]);
    $this->actingAs($fanja);
    $before = pageRows();

    // Hors de portée : autre équipe, sans responsable.
    $ticket->forceFill(['team_id' => $logistique->id, 'assigned_user_id' => null])->save();
    $conversation->forceFill(['team_id' => $logistique->id, 'assigned_user_id' => null])->save();

    $page = inertiaGet(route('notifications.index'))->assertOk();
    $bell = reloadBell(route('dashboard'), 'Dashboard')->assertOk();

    foreach ([$page->json('props.notifications.data'), $bell->json('props.notificationBell')] as $rows) {
        expect(array_column($rows, 'text'))->toBe([HIDDEN_TEXT, HIDDEN_TEXT, HIDDEN_TEXT])
            ->and(array_column($rows, 'detail'))->toBe([null, null, null])
            ->and(array_column($rows, 'canOpen'))->toBe([false, false, false])
            ->and(array_keys($rows[0]))->toBe(['id', 'text', 'detail', 'at', 'unread', 'canOpen']);
    }

    foreach ([$page, $bell] as $response) {
        $body = json_encode($response->json(), JSON_UNESCAPED_UNICODE);

        foreach ([$ticket->ticket_number, 'Zarasecret', 'Nomsecret', 'Sophie', 'En attente', 'Résolu', 'ticket_id', 'conversation_id'] as $secret) {
            expect($body)->not->toContain($secret);
        }
    }

    $ticket->forceFill(['team_id' => $support->id])->save();
    $conversation->forceFill(['team_id' => $support->id])->save();

    expect(pageRows())->toBe($before)
        ->and(array_column($before, 'canOpen'))->toBe([true, true, true]);
});

it('shows the generic text for a type or a status written by a later version (E05-REQ-17)', function () {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    $ids = ['ticket_id' => $data['tickets']['T']->id, 'by_user_id' => $data['users']['admin']->id];
    Notification::factory()->create(['user_id' => $hery->id, 'type' => 'ticket.escalated', 'data' => $ids]);
    Notification::factory()->create(['user_id' => $hery->id, 'type' => 'ticket.status_changed', 'data' => [...$ids, 'from' => 'open', 'to' => 'blocked']]);
    $this->actingAs($hery);

    $rows = pageRows();

    expect(array_column($rows, 'text'))->toBe([HIDDEN_TEXT, HIDDEN_TEXT])
        ->and(array_column($rows, 'canOpen'))->toBe([false, false]);
});

it('runs the same queries for one row as for ten, bell and page (E05-REQ-17)', function () {
    $data = assignmentTickets();
    ['fanja' => $fanja, 'supervisor' => $sophie] = $data['users'];
    $row = fn (string $type, array $ids) => Notification::factory()->create([
        'user_id' => $fanja->id, 'type' => $type, 'data' => [...$ids, 'by_user_id' => $sophie->id],
    ]);
    $row('conversation.assigned', ['conversation_id' => $data['conversations']['F']->id]);
    $this->actingAs($fanja);

    $bellQueries = function (): int {
        reloadBell(route('dashboard'), 'Dashboard')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        reloadBell(route('dashboard'), 'Dashboard')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $pageOfOne = countQueries(route('notifications.index'));
    $bellOfOne = $bellQueries();

    foreach (range(1, 3) as $i) {
        $row('conversation.unassigned', ['conversation_id' => $data['conversations']['C']->id]);
        $row('ticket.assigned', ['ticket_id' => $data['tickets']['T']->id]);
        $row('ticket.status_changed', ['ticket_id' => $data['tickets']['F']->id, 'from' => 'new', 'to' => 'open']);
    }

    expect(countQueries(route('notifications.index')))->toBe($pageOfOne)
        ->and($bellQueries())->toBe($bellOfOne)
        ->and(pageRows())->toHaveCount(10);
});

it('does not read the page list on a partial reload of the bell (E05-REQ-17)', function () {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    Notification::factory()->create(['user_id' => $hery->id]);
    $this->actingAs($hery);

    DB::enableQueryLog();
    reloadBell(route('notifications.index', ['page' => 9]), 'notifications/Index')->assertOk();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $pageReads = array_filter($queries, fn (string $query): bool => str_contains($query, 'from "notifications"')
        && (str_contains($query, 'aggregate') || str_contains($query, 'limit 50')));

    expect($pageReads)->toBe([]);
});
