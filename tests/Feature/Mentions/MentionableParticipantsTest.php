<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Support\Facades\Http;

/*
 * Participants proposés après « @ » dans une réponse (E05-REQ-31, Q65, Q75).
 * Fixture `mentionGroup()`.
 */

beforeEach(function () {
    $this->data = mentionGroup();
    $this->conversation = $this->data['conversation'];
    $this->actingAs($this->data['agent']);
});

it('proposes the present members by name, without the bot, the service account or who left, and calls nothing (E05-REQ-31)', function () {
    addGroupMember($this->conversation, ['first_name' => 'Telegram', 'telegram_user_id' => 777000]);

    expect(groupMembersProp($this->conversation))->toBe([
        ['id' => $this->data['andry']->id, 'name' => 'Andry', 'token' => 'Andry', 'detail' => "sans nom d'utilisateur"],
        ['id' => $this->data['lova']->id, 'name' => 'Lova', 'token' => '@lova_tana', 'detail' => '@lova_tana'],
    ]);
    Http::assertNothingSent();
});

it('leaves the list out of an ordinary visit (E05-REQ-31)', function () {
    expect(inertiaGet(route('conversations.show', $this->conversation))->assertOk()->json('props'))
        ->not->toHaveKey('groupMembers');
});

it('gives an empty list without the right to reply (E05-REQ-31, INV-1)', function () {
    $observer = User::factory()->withRole(RoleName::Observer)->create();
    $this->conversation->team->members()->attach($observer);
    $this->actingAs($observer);

    expect(groupMembersProp($this->conversation))->toBe([]);
});

it('gives an empty list for a private chat (E05-REQ-31)', function () {
    $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $this->conversation->chat->telegram_bot_id]);
    $private = ConversationFactory::new()->forChat($chat)->state(['team_id' => $this->conversation->team_id])->create();
    addGroupMember($private, ['first_name' => 'Rado']);

    expect(groupMembersProp($private))->toBe([]);
});

it('tells two members of the same name without username apart by their Telegram id (E05-REQ-31)', function () {
    $other = addGroupMember($this->conversation, ['first_name' => 'andry', 'telegram_user_id' => 810009]);

    $details = array_column(groupMembersProp($this->conversation), 'detail', 'id');

    expect($details[$this->data['andry']->id])->toBe("sans nom d'utilisateur · ID 810002")
        ->and($details[$other->id])->toBe("sans nom d'utilisateur · ID 810009")
        ->and($details[$this->data['lova']->id])->toBe('@lova_tana');
});

it('cleans a name that Telegram would read as something else (E05-REQ-33)', function (array $names, string $token) {
    $member = addGroupMember($this->conversation, $names);

    $row = collect(groupMembersProp($this->conversation))->firstWhere('id', $member->id);

    expect($row['token'])->toBe($token)->and($row['name'])->toBe($token);
})->with([
    'another username' => [['first_name' => '@lova_tana'], 'lova_tana'],
    'new line' => [['first_name' => "A\nB"], 'A B'],
    'first and last name' => [['first_name' => ' Jean ', 'last_name' => "  Paul\t"], 'Jean Paul'],
    'blank' => [['first_name' => "  \u{200B} "], 'Participant'],
    'no name' => [['first_name' => null], 'Participant'],
]);
