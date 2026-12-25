<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Models\Mention;
use Illuminate\Support\Facades\DB;

/*
 * Collègues proposés et acceptés (E05-REQ-26, 27, Q64, Q74) : la politique
 * `view` de l'élément, jamais une seconde règle.
 */

beforeEach(function () {
    resetTicketNumbers();
    $this->data = assignmentTickets();
});

it('proposes the active colleagues who see the conversation, by name, never the author (E05-REQ-26)', function () {
    $this->actingAs($this->data['users']['agent']);

    expect(mentionableNames($this->data['conversations']['S-open']))
        ->toBe(['Admin Test', 'Fanja', 'Lina', 'Olivia Observatrice', 'Sophie Superviseur']);
});

it('proposes the assignee outside the team (E05-REQ-26)', function () {
    $this->actingAs($this->data['users']['lina']);

    expect(mentionableNames($this->data['conversations']['L-assigned']))->toContain('Hery R.');
});

it('proposes the requester and the intervenant for a comment (E05-REQ-26)', function () {
    $direction = openTicket($this->data['users']['fanja'], $this->data['teams']['Logistique']);
    $this->actingAs($this->data['users']['admin']);

    expect(mentionableNames($direction))->toContain('Fanja');

    $this->actingAs($this->data['users']['agent']);
    expect(mentionableNames($this->data['tickets']['T']))->toContain('Ivan Intervenant', 'Admin Test')
        ->not->toContain('Hery R.', 'Lova', 'Ancien Agent');
});

it('distinguishes two homonyms by their teams, and details nobody else (E05-REQ-26)', function () {
    $other = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Fanja']);
    $this->data['teams']['Logistique']->members()->attach($other);
    $this->actingAs($this->data['users']['agent']);

    $rows = mentionablesProp($this->data['conversations']['S-open']);
    $details = array_column($rows, 'detail', 'id');

    expect($details[$this->data['users']['fanja']->id])->toBe('Support')
        ->and($details[$other->id])->toBe('Logistique')
        ->and(array_filter($details))->toHaveCount(2)
        ->and(array_keys($rows[0]))->toBe(['id', 'name', 'detail']);
});

it('adds the role when the teams do not tell two homonyms apart (E05-REQ-26)', function () {
    $sameTeam = User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Fanja']);
    $this->data['teams']['Support']->members()->attach($sameTeam);
    $first = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Zo']);
    $second = User::factory()->withRole(RoleName::Admin)->create(['name' => 'zo']);
    $alone = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Fanja']);
    $this->data['teams']['Logistique']->members()->attach($alone);
    $this->actingAs($this->data['users']['agent']);

    $details = array_column(mentionablesProp($this->data['conversations']['S-open']), 'detail', 'id');

    expect($details[$this->data['users']['fanja']->id])->toBe('Support · Agent relation client')
        ->and($details[$sameTeam->id])->toBe('Support · Superviseur')
        ->and($details[$alone->id])->toBe('Logistique')
        ->and($details[$first->id])->toBe('Administrateur')
        ->and($details[$second->id])->toBe('Administrateur');
});

it('gives an empty list to who may not write (E05-REQ-26)', function () {
    $this->actingAs($this->data['users']['observer']);

    expect(mentionablesProp($this->data['conversations']['S-open']))->toBe([])
        ->and(mentionablesProp($this->data['tickets']['T']))->toBe([]);
});

it('sends nothing and reads no colleague on an ordinary visit (E05-REQ-26)', function (string $element) {
    $this->actingAs($this->data['users']['agent']);
    $target = $element === 'ticket' ? $this->data['tickets']['T'] : $this->data['conversations']['S-open'];
    $url = route($element === 'ticket' ? 'tickets.show' : 'conversations.show', $target);
    $colleagueQueries = fn (): int => count(array_filter(
        array_column(DB::getQueryLog(), 'query'),
        fn (string $query): bool => str_contains($query, '"users"."id" != ?'),
    ));

    DB::enableQueryLog();
    $props = inertiaGet($url)->assertOk()->json('props');
    $ordinary = $colleagueQueries();
    DB::flushQueryLog();
    mentionablesProp($target);
    $asked = $colleagueQueries();
    DB::disableQueryLog();

    expect($props)->not->toHaveKey('mentionables')
        ->and($ordinary)->toBe(0)
        ->and($asked)->toBeGreaterThan(0);
})->with(['conversation', 'ticket']);

it('proposes and accepts an account if and only if it is active, not the author and sees the element (E05-REQ-26, E05-REQ-27)', function (RoleName $role, bool $active) {
    ['users' => $users, 'teams' => $teams, 'conversations' => $conversations, 'tickets' => $tickets] = $this->data;
    $author = $users['admin'];
    $make = function (string $name) use ($role, $active): User {
        $factory = User::factory()->withRole($role);

        return ($active ? $factory : $factory->inactive())->create(['name' => $name]);
    };

    $accounts = [
        'member' => $make('Member'),
        'assignee' => $make('Assignee'),
        'requester' => $make('Requester'),
        'outside' => $make('Outside'),
    ];
    $teams['Support']->members()->attach($accounts['member']);
    $conversations['L-free']->forceFill(['assigned_user_id' => $accounts['assignee']->id])->save();

    $elements = [
        [$conversations['S-open'], 'content', fn ($element, array $payload) => storeNote($element, $payload)],
        [$conversations['L-free'], 'content', fn ($element, array $payload) => storeNote($element, $payload)],
        [$tickets['T'], 'body', fn ($element, array $payload) => storeTicketComment($element, $payload)],
        [openTicket($author, $teams['Logistique'], $accounts['assignee']), 'body', fn ($element, array $payload) => storeTicketComment($element, $payload)],
        [openTicket($accounts['requester'], $teams['Logistique']), 'body', fn ($element, array $payload) => storeTicketComment($element, $payload)],
    ];
    $this->actingAs($author);

    foreach ($elements as $index => [$element, $field, $store]) {
        $proposed = array_column(mentionablesProp($element), 'id');

        expect($proposed)->not->toContain($author->id);

        foreach ($accounts as $relation => $account) {
            $label = "element {$index}, {$relation}";
            $expected = $active && $element->newQuery()->visibleTo($account)->whereKey($element->getKey())->exists();
            $text = "@{$account->name}";

            expect(in_array($account->id, $proposed, true))->toBe($expected, $label);

            $response = $store($element, [$field => $text, 'mentions' => [mentionEntry($account, $text)]])->assertRedirect();

            expect(session()->has('errors'))->toBe(! $expected, $label);
            $expected ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('mentions');
            session()->forget('errors');
        }
    }

    expect(Mention::query()->pluck('mentioned_user_id')->contains($author->id))->toBeFalse();
})->with(RoleName::cases())->with(['active' => true, 'inactive' => false]);
