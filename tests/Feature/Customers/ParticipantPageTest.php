<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use Database\Factories\TelegramChatFactory;

it('shows the Telegram identity, the linked customers and the known groups, the departed one marked (E04-REQ-09)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['observer']);
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    receiveTelegramUpdate($bot, 'group_text_livreurs');

    $participant = TelegramParticipant::query()->where('telegram_user_id', 5000000001)->sole();
    $livreurs = TelegramChat::query()->where('title', 'Livreurs Tamatave')->sole();
    TelegramChatMember::query()
        ->where('telegram_chat_id', $livreurs->id)
        ->where('telegram_participant_id', $participant->id)
        ->update(['left_at' => now(), 'status' => 'left']);
    $zebra = Customer::factory()->create(['name' => 'Zèbre']);
    $alpha = Customer::factory()->create(['name' => 'alpha']);
    $participant->customers()->attach([$zebra->id, $alpha->id]);

    $props = inertiaGet(route('participants.show', $participant))->assertOk()->json('props');

    expect($props['participant'])->toBe([
        'id' => $participant->id,
        'telegramId' => 5000000001,
        'firstName' => 'Andry',
        'lastName' => null,
        'username' => 'andry_r',
        'name' => 'Andry',
    ])
        ->and($props['customers'])->toBe([['id' => $alpha->id, 'name' => 'alpha'], ['id' => $zebra->id, 'name' => 'Zèbre']])
        ->and(array_column($props['groups'], 'title'))->toBe(['Livreurs Tamatave', 'Revendeurs Tana'])
        ->and(array_column($props['groups'], 'left'))->toBe([true, false])
        ->and($props['can']['manage'])->toBeFalse();
});

it('marks a kicked member as departed and ignores private chats in the known groups', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $bot = TelegramBot::factory()->create();
    $kicked = TelegramChatFactory::new()->group(null)->create(['telegram_bot_id' => $bot->id, 'telegram_chat_id' => -1001111]);
    $private = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
    TelegramChatMember::factory()->create(['telegram_chat_id' => $kicked->id, 'telegram_participant_id' => $participant->id, 'status' => 'kicked']);
    TelegramChatMember::factory()->create(['telegram_chat_id' => $private->id, 'telegram_participant_id' => $participant->id]);

    $groups = inertiaGet(route('participants.show', $participant))->assertOk()->json('props.groups');

    expect($groups)->toBe([['id' => $kicked->id, 'title' => 'Groupe -1001111', 'left' => true]]);
});

it('limits the participant conversations to the perimeter, and hides them from the intervenant (E04-REQ-10)', function () {
    $data = conversationPerimeter();
    $participant = TelegramParticipant::factory()->create();
    foreach (['S-open', 'L-free'] as $name) {
        Message::factory()->for($data['conversations'][$name])->create(['sender_participant_id' => $participant->id]);
    }

    $this->actingAs($data['users']['agent']);
    $agent = inertiaGet(route('participants.show', $participant))->assertOk()->json('props.conversations');
    $this->actingAs($data['users']['intervenant']);
    $intervenant = inertiaGet(route('participants.show', $participant))->assertOk()->json('props.conversations');

    expect(array_column($agent, 'id'))->toBe([$data['conversations']['S-open']->id])
        ->and($intervenant)->toBeNull();
});

it('keeps one participant for a renamed user in two groups (E04-REQ-11)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    receiveTelegramUpdate($bot, 'group_text_livreurs');
    receiveTelegramUpdate($bot, 'group_text_new_username');

    $participant = TelegramParticipant::query()->sole();
    $props = inertiaGet(route('participants.show', $participant))->assertOk()->json('props');

    expect($participant->telegram_user_id)->toBe(5000000001)
        ->and($props['participant']['username'])->toBe('andry_tana')
        ->and($props['groups'])->toHaveCount(2);
});
