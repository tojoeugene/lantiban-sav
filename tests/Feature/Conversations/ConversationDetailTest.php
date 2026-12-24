<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramParticipant;
use Database\Factories\AttachmentFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TelegramChatMemberFactory;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Props de la page d'une conversation, vue par l'utilisateur connecté.
 *
 * @return array<string, mixed>
 */
function detailProps(Conversation $conversation, string $query = ''): array
{
    return inertiaGet(route('conversations.show', $conversation).$query)->assertOk()->json('props');
}

/**
 * Conversation privée de l'équipe Support, avec son interlocuteur.
 *
 * @param  array<string, mixed>  $participant
 * @return array{0: Conversation, 1: TelegramParticipant}
 */
function privateConversation(array $data, array $participant = []): array
{
    $bot = TelegramBot::factory()->create(['default_team_id' => $data['teams']['Support']->id]);
    $chatState = isset($participant['telegram_user_id']) ? ['telegram_chat_id' => $participant['telegram_user_id']] : [];
    $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id, ...$chatState]);
    $person = TelegramParticipantFactory::new()->create(['telegram_user_id' => $chat->telegram_chat_id, ...$participant]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($data['teams']['Support'])->create();

    return [$conversation, $person];
}

it('shows the 50 most recent messages oldest first, and the previous block on demand', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $ids = [];
    foreach (range(1, 60) as $i) {
        $ids[$i] = Message::factory()->for($conversation)->create(['telegram_date' => Carbon::parse('2026-01-01 08:00:00 UTC')->addMinutes($i)])->id;
    }

    $first = detailProps($conversation)['thread'];
    $second = detailProps($conversation, '?fil=2')['thread'];
    $invalid = detailProps($conversation, '?fil=abc')['thread'];

    expect(array_column($first['messages'], 'id'))->toBe(array_values(array_slice($ids, 10, 50)))
        ->and($first['hasPrevious'])->toBeTrue()
        ->and($first['blocks'])->toBe(1)
        ->and(array_column($second['messages'], 'id'))->toBe(array_values($ids))
        ->and($second['hasPrevious'])->toBeFalse()
        ->and($second['blocks'])->toBe(2)
        ->and($invalid['blocks'])->toBe(1)
        ->and(array_column($invalid['messages'], 'id'))->toBe(array_column($first['messages'], 'id'));
});

it('has no previous block for exactly 50 messages', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    Message::factory()->for($conversation)->count(50)->create();

    expect(detailProps($conversation)['thread']['hasPrevious'])->toBeFalse();
});

it('clamps the requested block count to 20 (1 000 messages) without an error, and offers no block beyond', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $base = Carbon::parse('2026-01-01 00:00:00 UTC');
    $rows = [];
    for ($i = 1; $i <= 1010; $i++) {
        $rows[] = [
            'conversation_id' => $conversation->id,
            'telegram_chat_id' => $conversation->telegram_chat_id,
            'telegram_message_id' => $i,
            'direction' => 'incoming',
            'message_type' => 'text',
            'content' => "m{$i}",
            'telegram_date' => $base->copy()->addSeconds($i),
            'created_at' => $base,
            'updated_at' => $base,
        ];
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('messages')->insert($chunk);
    }

    $atCap = detailProps($conversation, '?fil=20')['thread'];
    $beyond = detailProps($conversation, '?fil=21')['thread'];
    $huge = detailProps($conversation, '?fil=99999999999999999999')['thread'];
    $below = detailProps($conversation, '?fil=19')['thread'];

    expect($atCap['blocks'])->toBe(20)
        ->and($atCap['messages'])->toHaveCount(1000)
        ->and($atCap['hasPrevious'])->toBeFalse()
        ->and($beyond['blocks'])->toBe(20)
        ->and($beyond['messages'])->toHaveCount(1000)
        ->and($huge['blocks'])->toBe(20)
        ->and($below['blocks'])->toBe(19)
        ->and($below['hasPrevious'])->toBeTrue();
});

it('orders by Telegram date, then registration date, then id, and shows the same date', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $incoming = Message::factory()->for($conversation)->create(['telegram_date' => Carbon::parse('2026-01-01 10:00:00 UTC'), 'created_at' => Carbon::parse('2026-01-01 12:00:00 UTC')]);
    $note = Message::factory()->for($conversation)->internal($data['users']['agent'])->create(['created_at' => Carbon::parse('2026-01-01 09:30:00 UTC')]);
    $twinA = Message::factory()->for($conversation)->create(['telegram_date' => Carbon::parse('2026-01-01 10:30:00 UTC')]);
    $twinB = Message::factory()->for($conversation)->create(['telegram_date' => Carbon::parse('2026-01-01 10:30:00 UTC')]);

    $messages = detailProps($conversation)['thread']['messages'];

    expect(array_column($messages, 'id'))->toBe([$note->id, $incoming->id, $twinA->id, $twinB->id])
        ->and(array_column($messages, 'sentAt'))->toBe([
            '2026-01-01T09:30:00Z',
            '2026-01-01T10:00:00Z',
            '2026-01-01T10:30:00Z',
            '2026-01-01T10:30:00Z',
        ]);
});

it('names the author of incoming messages, replies and notes', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = TelegramBot::factory()->create(['default_team_id' => $data['teams']['Support']->id]);
    $chat = TelegramChatFactory::new()->group()->create(['telegram_bot_id' => $bot->id]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($data['teams']['Support'])->create();
    $lova = TelegramParticipantFactory::new()->create(['first_name' => 'Lova', 'last_name' => null]);
    $incoming = Message::factory()->for($conversation)->create(['sender_participant_id' => $lova->id, 'telegram_date' => now()->subMinutes(3)]);
    $reply = Message::factory()->for($conversation)->outgoing($data['users']['agent'])->create(['telegram_date' => now()->subMinutes(2)]);
    $note = Message::factory()->for($conversation)->internal($data['users']['agent'])->create(['created_at' => now()->subMinute()]);

    $messages = collect(detailProps($conversation)['thread']['messages'])->keyBy('id');

    expect($messages[$incoming->id]['author'])->toBe('Lova')
        ->and($messages[$reply->id]['author'])->toBe('Hery R.')
        ->and($messages[$note->id]['author'])->toBe('Hery R.');
});

it('tells incoming, outgoing and internal messages apart, and shows notes to the observer', function () {
    $data = conversationPerimeter();
    [$conversation] = privateConversation($data);
    $incoming = Message::factory()->for($conversation)->create(['telegram_date' => now()->subMinutes(3)]);
    $outgoing = Message::factory()->for($conversation)->outgoing($data['users']['agent'])->create(['telegram_date' => now()->subMinutes(2)]);
    $internal = Message::factory()->for($conversation)->internal($data['users']['agent'])->create(['created_at' => now()->subMinute()]);

    foreach (['agent', 'observer'] as $who) {
        $this->actingAs($data['users'][$who]);
        $messages = detailProps($conversation)['thread']['messages'];

        expect(array_column($messages, 'id'))->toBe([$incoming->id, $outgoing->id, $internal->id], $who)
            ->and(array_column($messages, 'direction'))->toBe(['incoming', 'outgoing', 'internal'], $who);
    }
});

it('quotes the replied message with its author and excerpt', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $lova = TelegramParticipantFactory::new()->create(['first_name' => 'Lova', 'last_name' => null]);
    $quoted = Message::factory()->for($conversation)->create(['sender_participant_id' => $lova->id, 'content' => 'Le colis est où ?', 'telegram_date' => now()->subMinutes(5)]);
    $answer = Message::factory()->for($conversation)->create(['reply_to_message_id' => $quoted->id, 'telegram_date' => now()->subMinutes(4)]);
    $photo = Message::factory()->for($conversation)->ofType(MessageType::Photo)->create(['reply_to_message_id' => $quoted->id, 'telegram_date' => now()->subMinutes(3)]);
    $toPhoto = Message::factory()->for($conversation)->create(['reply_to_message_id' => $photo->id, 'telegram_date' => now()->subMinutes(2)]);

    $messages = collect(detailProps($conversation)['thread']['messages'])->keyBy('id');

    expect($messages[$answer->id]['replyTo'])->toBe(['author' => 'Lova', 'excerpt' => 'Le colis est où ?'])
        ->and($messages[$quoted->id]['replyTo'])->toBeNull()
        ->and($messages[$toPhoto->id]['replyTo']['excerpt'])->toBe('Photo');
});

it('explains a message with neither text nor file', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $location = Message::factory()->for($conversation)->ofType(MessageType::Location)->create(['telegram_date' => now()->subMinutes(3)]);
    $unsupported = Message::factory()->for($conversation)->ofType(MessageType::Unsupported)->create(['telegram_date' => now()->subMinutes(2)]);
    $photo = Message::factory()->for($conversation)->ofType(MessageType::Photo)->create(['telegram_date' => now()->subMinute()]);

    $messages = collect(detailProps($conversation)['thread']['messages'])->keyBy('id');

    expect($messages[$location->id]['notice'])->toBe('Position · À consulter dans Telegram')
        ->and($messages[$location->id]['content'])->toBeNull()
        ->and($messages[$unsupported->id]['notice'])->toBe('Contenu non pris en charge. À consulter dans Telegram.')
        ->and($messages[$photo->id]['notice'])->toBe('Photo · À consulter dans Telegram')
        ->and($messages[$photo->id]['content'])->toBeNull();
});

it('shows a pending file without exposing its Telegram reference', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    $photo = Message::factory()->for($conversation)->ofType(MessageType::Photo, 'Routeur abîmé')->create();
    $attachment = AttachmentFactory::new()->pending()->create([
        'message_id' => $photo->id,
        'original_name' => 'routeur.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 4096,
        'telegram_file_id' => 'SECRET-FILE-ID-123456',
        'storage_path' => 'private/secret/path.jpg',
    ]);

    $response = inertiaGet(route('conversations.show', $conversation))->assertOk();
    $message = $response->json('props.thread.messages.0');
    $body = $response->getContent();

    expect($message['notice'])->toBeNull()
        ->and($message['content'])->toBe('Routeur abîmé')
        ->and($message['attachments'])->toBe([[
            'id' => $attachment->id,
            'status' => 'pending',
            'name' => 'routeur.jpg',
            'mimeType' => 'image/jpeg',
            'size' => 4096,
            'previewable' => false,
            'notice' => 'Récupération du fichier…',
        ]])
        ->and($body)->not->toContain('SECRET-FILE-ID-123456')
        ->and($body)->not->toContain('private/secret/path.jpg')
        ->and($body)->not->toContain('telegram_file_id')
        ->and($body)->not->toContain('storage_path')
        ->and($body)->not->toContain('raw_payload');
});

it('marks the conversation read for the reader, and the response shows zero', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $conversation->forceFill(['unread_count' => 3])->save();

    $this->actingAs($data['users']['observer']);
    $props = detailProps($conversation);
    $row = collect($props['conversations']['data'])->firstWhere('id', $conversation->id);

    expect($conversation->fresh()->unread_count)->toBe(0)
        ->and($row['unreadCount'])->toBe(0)
        ->and($props['conversation']['id'])->toBe($conversation->id);

    $this->actingAs($data['users']['supervisor']);
    $next = collect(inertiaGet(route('conversations.index'))->json('props.conversations.data'))->firstWhere('id', $conversation->id);

    expect($next['unreadCount'])->toBe(0);
});

it('does not touch the updated_at of a conversation when it is marked read', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $conversation->forceFill(['unread_count' => 4])->save();
    $before = $conversation->fresh()->updated_at;
    $this->actingAs($data['users']['agent']);
    $this->travel(1)->hours();

    detailProps($conversation);

    expect($conversation->fresh()->updated_at->equalTo($before))->toBeTrue();
});

it('describes a private participant and no members', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation, $person] = privateConversation($data, ['first_name' => 'Andry', 'last_name' => 'Rakoto', 'username' => 'andry', 'telegram_user_id' => 5550001]);

    $props = detailProps($conversation);

    expect($props['conversation']['participant'])->toBe(['id' => $person->id, 'name' => 'Andry Rakoto', 'username' => 'andry', 'telegramId' => 5550001, 'customers' => []])
        ->and($props['conversation']['members'])->toBeNull()
        ->and($props['conversation']['kind'])->toBe('private')
        ->and($props['conversation']['bot'])->toBe(['name' => 'Lantiban SAV', 'username' => 'LantibanSAV_bot']);
});

it('describes a group with its bot and its present members, without the bot', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = TelegramBot::factory()->create(['default_team_id' => $data['teams']['Support']->id]);
    $chat = TelegramChatFactory::new()->forum('Revendeurs')->create(['telegram_bot_id' => $bot->id]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($data['teams']['Support'])->topic(11, 'Livraisons')->create();
    $member = fn (array $attributes, bool $left = false) => TelegramChatMemberFactory::new()
        ->state($left ? ['status' => 'left', 'left_at' => now()] : [])
        ->create([
            'telegram_chat_id' => $chat->id,
            'telegram_participant_id' => TelegramParticipantFactory::new()->create($attributes)->id,
        ]);
    $member(['first_name' => 'Zo', 'last_name' => null, 'username' => 'zo']);
    $member(['first_name' => 'Lova', 'last_name' => null, 'username' => null]);
    $member(['first_name' => 'Rivo', 'last_name' => null], left: true);
    $member(['telegram_user_id' => $bot->telegram_bot_id, 'first_name' => 'Lantiban SAV', 'last_name' => null, 'is_bot' => true]);

    $props = detailProps($conversation)['conversation'];

    expect(array_column($props['members'], 'name'))->toBe(['Lova', 'Zo'])
        ->and($props['members'][1]['username'])->toBe('zo')
        ->and($props['members'][0]['username'])->toBeNull()
        ->and($props['participant'])->toBeNull()
        ->and($props['bot'])->toBe(['name' => 'Lantiban SAV', 'username' => 'LantibanSAV_bot'])
        ->and($props['kind'])->toBe('group')
        ->and($props['topic'])->toBe('# Livraisons')
        ->and($props['title'])->toBe('Revendeurs');
});

it('makes the observer read-only and lets the agent and the administrator act', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];

    $this->actingAs($data['users']['observer']);
    $observer = detailProps($conversation)['conversation'];
    $this->actingAs($data['users']['agent']);
    $agent = detailProps($conversation)['conversation'];
    $this->actingAs($data['users']['admin']);
    $admin = detailProps($conversation)['conversation'];

    expect($observer['readOnly'])->toBeTrue()
        ->and($observer['can'])->toBe(['reply' => false, 'addNote' => false, 'update' => false, 'linkCustomer' => false, 'createTicket' => false, 'attachMessages' => false, 'assign' => false, 'selfAssign' => false])
        ->and($agent['readOnly'])->toBeFalse()
        ->and($agent['can'])->toBe(['reply' => true, 'addNote' => true, 'update' => true, 'linkCustomer' => true, 'createTicket' => true, 'attachMessages' => true, 'assign' => false, 'selfAssign' => true])
        ->and($admin['readOnly'])->toBeFalse()
        ->and($admin['can'])->toBe(['reply' => true, 'addNote' => true, 'update' => true, 'linkCustomer' => true, 'createTicket' => true, 'attachMessages' => true, 'assign' => true, 'selfAssign' => false]);
});

it('returns both the list and the detail on the same page component', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $conversation = $data['conversations']['S-open'];

    $response = inertiaGet(route('conversations.show', $conversation))->assertOk();

    expect($response->json('component'))->toBe('conversations/Index')
        ->and($response->json('props.conversations.data'))->not->toBeEmpty()
        ->and($response->json('props.conversation.id'))->toBe($conversation->id)
        ->and($response->json('props.thread.messages'))->toBe([])
        ->and($response->json('props.thread.hasPrevious'))->toBeFalse();
});

it('sends the edit date of an edited message in ISO 8601 UTC', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$conversation] = privateConversation($data);
    Message::factory()->for($conversation)->create([
        'telegram_date' => Carbon::parse('2026-01-01 10:00:00 UTC'),
        'edited_at' => Carbon::parse('2026-01-01 10:05:00 UTC'),
    ]);

    $message = detailProps($conversation)['thread']['messages'][0];

    expect($message['sentAt'])->toBe('2026-01-01T10:00:00Z')
        ->and($message['editedAt'])->toBe('2026-01-01T10:05:00Z');
});

it('lists the customers linked to the private participant by name, with the right to link them (E04-REQ-12)', function () {
    $data = conversationPerimeter();
    [$conversation, $person] = privateConversation($data);
    $zebre = Customer::factory()->create(['name' => 'Zèbre']);
    $analakely = Customer::factory()->create(['name' => 'Boutique Analakely']);
    $this->actingAs($data['users']['agent']);

    $before = detailProps($conversation)['conversation'];
    $person->customers()->attach([$zebre->id, $analakely->id]);
    $after = detailProps($conversation)['conversation'];
    $this->actingAs($data['users']['observer']);
    $observer = detailProps($conversation)['conversation'];

    expect($before['participant']['customers'])->toBe([])
        ->and($after['participant']['customers'])->toBe([['id' => $analakely->id, 'name' => 'Boutique Analakely'], ['id' => $zebre->id, 'name' => 'Zèbre']])
        ->and($before['can']['linkCustomer'])->toBeTrue()
        ->and($observer['can']['linkCustomer'])->toBeFalse();
});

it('gives each group member an id for the participant page and no customers block (E04-REQ-12)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = TelegramBot::factory()->create(['default_team_id' => $data['teams']['Support']->id]);
    $chat = TelegramChatFactory::new()->group('Revendeurs')->create(['telegram_bot_id' => $bot->id]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($data['teams']['Support'])->create();
    $person = TelegramParticipantFactory::new()->create(['first_name' => 'Zo', 'last_name' => null]);
    TelegramChatMemberFactory::new()->create(['telegram_chat_id' => $chat->id, 'telegram_participant_id' => $person->id]);

    $members = detailProps($conversation)['conversation']['members'];

    expect($members)->toBe([['id' => $person->id, 'name' => 'Zo', 'username' => null]]);
});
