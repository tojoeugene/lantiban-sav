<?php

namespace App\Domain\Mentions\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Enums\MentionType;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Mentions\MentionText;
use App\Domain\Mentions\Models\Mention;

/**
 * Enregistre les mentions internes d'une note ou d'un commentaire (R18, Q64,
 * Q74), dans la transaction de l'appelant. L'accès des comptes est déjà vérifié
 * par la requête ; ici, seul le texte décide de ce qui reste une mention.
 */
class RecordMentions
{
    public function __construct(private readonly MentionText $text) {}

    /**
     * @param  list<MentionedColleague>  $mentions
     */
    public function onMessage(int $authorId, int $messageId, int $conversationId, string $content, array $mentions): void
    {
        $userIds = $this->write('message_id', $messageId, $content, $mentions);

        if ($userIds !== []) {
            ColleaguesMentioned::dispatch($conversationId, null, $authorId, $userIds);
        }
    }

    /**
     * @param  list<MentionedColleague>  $mentions
     */
    public function onComment(int $authorId, int $commentId, int $ticketId, string $body, array $mentions): void
    {
        $userIds = $this->write('ticket_comment_id', $commentId, $body, $mentions);

        if ($userIds !== []) {
            ColleaguesMentioned::dispatch(null, $ticketId, $authorId, $userIds);
        }
    }

    /**
     * @param  list<MentionedColleague>  $mentions
     * @return list<int> les comptes mentionnés, sans répétition
     */
    private function write(string $parent, int $parentId, string $content, array $mentions): array
    {
        if ($mentions === []) {
            return [];
        }

        /** @var array<int, string> $names */
        $names = User::query()
            ->whereKey(array_map(fn (MentionedColleague $mention): int => $mention->userId, $mentions))
            ->pluck('name', 'id')
            ->all();
        $userIds = [];

        foreach ($this->text->accepted($content, $mentions, $names) as $mention) {
            Mention::query()->forceCreate([
                $parent => $parentId,
                'mentioned_user_id' => $mention->userId,
                'mention_type' => MentionType::Internal,
                'offset' => $mention->offset,
                'length' => $mention->length,
            ]);
            $userIds[$mention->userId] = $mention->userId;
        }

        return array_values($userIds);
    }
}
