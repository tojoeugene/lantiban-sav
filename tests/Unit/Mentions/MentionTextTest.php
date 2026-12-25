<?php

use App\Domain\Mentions\MentionedColleague;
use App\Domain\Mentions\MentionText;

/*
 * Ce qui reste une mention (Q74 §4), en unités UTF-16. Les mêmes cas sont
 * vérifiés côté navigateur dans `resources/js/lib/mentions.test.ts`.
 */

/**
 * @param  list<array{0: int, 1: int, 2: int}>  $mentions  compte, position, longueur
 * @return list<array{0: int, 1: int, 2: int}>
 */
function acceptedMentions(string $text, array $mentions): array
{
    return array_map(
        fn (MentionedColleague $m): array => [$m->id, $m->offset, $m->length],
        (new MentionText)->accepted(
            $text,
            array_map(fn (array $m): MentionedColleague => new MentionedColleague(...$m), $mentions),
            [1 => '@Fanja', 2 => '@Fanja R.', 3 => '@Zo 👍', 4 => '@Hélène'],
        ),
    );
}

it('keeps a mention whose text is exactly « @name » (E05-REQ-25)', function (string $text, array $mention) {
    expect(acceptedMentions($text, [$mention]))->toBe([$mention]);
})->with([
    'alone' => ['@Fanja', [1, 0, 6]],
    'after an emoji' => ['👍 Vois avec @Fanja, @inconnu', [1, 13, 6]],
    'emoji glued before' => ['👍@Fanja', [1, 2, 6]],
    'emoji in the name' => ['Ici @Zo 👍.', [3, 4, 6]],
    'accents' => ["@Hélène\nmerci", [4, 0, 7]],
    'on the line after a word' => ["Merci\n@Fanja", [1, 6, 6]],
    'name with a dot' => ['@Fanja R.', [2, 0, 9]],
    'sign after' => ['(@Fanja)', [1, 1, 6]],
]);

it('drops an altered, glued or impossible mention (E05-REQ-25)', function (string $text, array $mention) {
    expect(acceptedMentions($text, [$mention]))->toBe([]);
})->with([
    'cut name' => ['@Fan', [1, 0, 6]],
    'cut name, cut length' => ['@Fan', [1, 0, 4]],
    'letter after' => ['@Fanjaa', [1, 0, 6]],
    'digit after' => ['@Fanja2', [1, 0, 6]],
    'underscore after' => ['@Fanja_', [1, 0, 6]],
    'accent after' => ['@Fanjaé', [1, 0, 6]],
    'letter before' => ['x@Fanja', [1, 1, 6]],
    'digit before' => ['1@Fanja', [1, 1, 6]],
    'past the end' => ['@Fanja', [1, 1, 6]],
    'far past the end' => ['@Fanja', [1, PHP_INT_MAX, 6]],
    'huge length' => ['@Fanja', [1, 0, PHP_INT_MAX]],
    'inside a surrogate pair' => ['👍@Fanja', [1, 1, 6]],
    'wrong length' => ['@Fanja ok', [1, 0, 7]],
    'short length' => ['@Fanja', [1, 0, 5]],
    'another name' => ['@Fanja', [2, 0, 6]],
    'unknown account' => ['@Fanja', [99, 0, 6]],
    'other case' => ['@fanja', [1, 0, 6]],
]);

it('records only the longer of two names that share a prefix (E05-REQ-25)', function () {
    expect(acceptedMentions('@Fanja R.', [[2, 0, 9]]))->toBe([[2, 0, 9]]);
});

it('keeps the first of two entries on the same text and sorts by position (E05-REQ-25)', function () {
    expect(acceptedMentions('@Fanja R. ok', [[2, 0, 9], [1, 0, 6]]))->toBe([[2, 0, 9]])
        ->and(acceptedMentions('@Fanja R. ok', [[1, 0, 6], [2, 0, 9]]))->toBe([[1, 0, 6]])
        ->and(acceptedMentions('@Fanja', [[1, 0, 6], [1, 0, 6]]))->toBe([[1, 0, 6]])
        ->and(acceptedMentions('@Fanja puis @Fanja', [[1, 12, 6], [1, 0, 6]]))->toBe([[1, 0, 6], [1, 12, 6]]);
});
