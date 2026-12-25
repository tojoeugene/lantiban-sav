<?php

use App\Domain\Mentions\Actions\TelegramEntities;
use App\Domain\Mentions\Enums\MentionType;
use App\Domain\Mentions\Models\Mention;

/*
 * Entités reconstruites à partir du texte et des mentions enregistrées
 * (E05-REQ-32, 33, INV-2).
 */

function recordedMention(int $offset, int $length, MentionType $type = MentionType::Telegram): Mention
{
    return (new Mention)->forceFill([
        'mention_type' => $type,
        'mentioned_telegram_user_id' => $type === MentionType::Telegram ? 810002 : null,
        'offset' => $offset,
        'length' => $length,
    ]);
}

it('takes the UTF-16 slice as the first name, in order of position (E05-REQ-32)', function () {
    $entities = (new TelegramEntities)->handle("👨‍👩‍👧 Merci\nAndry et Zo 👍", [recordedMention(24, 5), recordedMention(15, 5)]);

    expect($entities)->toBe([
        ['type' => 'text_mention', 'offset' => 15, 'length' => 5, 'user' => ['id' => 810002, 'is_bot' => false, 'first_name' => 'Andry']],
        ['type' => 'text_mention', 'offset' => 24, 'length' => 5, 'user' => ['id' => 810002, 'is_bot' => false, 'first_name' => 'Zo 👍']],
    ]);
});

it('gives no entity for a username, an internal row or a missing text (E05-REQ-33, INV-2)', function () {
    $entities = new TelegramEntities;

    expect($entities->handle('@lova_tana', [recordedMention(0, 10)]))->toBe([])
        ->and($entities->handle('@Fanja', [recordedMention(0, 6, MentionType::Internal)]))->toBe([])
        ->and($entities->handle('Fanja', [recordedMention(0, 5, MentionType::Internal)]))->toBe([])
        ->and($entities->handle(null, [recordedMention(0, 5)]))->toBe([]);
});
