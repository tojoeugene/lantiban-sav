<?php

namespace App\Domain\Mentions\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Enums\MentionType;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Mentions\MentionText;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Mentions\ParticipantToken;
use App\Domain\Mentions\Queries\MentionableParticipants;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;

/**
 * Enregistre les mentions internes d'une note ou d'un commentaire (R18, Q64,
 * Q74) et les mentions Telegram d'une réponse (Q65, Q75), dans la transaction de
 * l'appelant. Comptes et participants sont déjà vérifiés par la requête ; ici,
 * seul le texte décide de ce qui reste une mention.
 */
class RecordMentions
{
    public function __construct(
        private readonly MentionText $text,
        private readonly MentionableParticipants $participants,
        private readonly ParticipantToken $token,
    ) {}

    /**
     * @param  list<MentionedColleague>  $mentions
     */
    public function onMessage(int $authorId, int $messageId, int $conversationId, #[\SensitiveParameter] string $content, array $mentions): void
    {
        $userIds = $this->write('message_id', $messageId, $content, $mentions);

        if ($userIds !== []) {
            ColleaguesMentioned::dispatch($conversationId, null, $authorId, $userIds);
        }
    }

    /**
     * @param  list<MentionedColleague>  $mentions
     */
    public function onComment(int $authorId, int $commentId, int $ticketId, #[\SensitiveParameter] string $body, array $mentions): void
    {
        $userIds = $this->write('ticket_comment_id', $commentId, $body, $mentions);

        if ($userIds !== []) {
            ColleaguesMentioned::dispatch(null, $ticketId, $authorId, $userIds);
        }
    }

    /**
     * Mentions Telegram d'une réponse : aucun événement ni notification.
     *
     * @param  list<MentionedColleague>  $mentions
     */
    public function onReply(int $messageId, TelegramChat $chat, #[\SensitiveParameter] string $content, array $mentions): void
    {
        if ($mentions === []) {
            return;
        }

        $participants = $this->participants->resolve($chat, array_map(fn (MentionedColleague $mention): int => $mention->id, $mentions));
        $tokens = $participants->map(fn (TelegramParticipant $participant): string => $this->token->for($participant))->all();

        foreach ($this->text->accepted($content, $mentions, $tokens) as $mention) {
            Mention::query()->forceCreate([
                'message_id' => $messageId,
                'mentioned_telegram_user_id' => $participants->get($mention->id)?->telegram_user_id,
                'mention_type' => MentionType::Telegram,
                'offset' => $mention->offset,
                'length' => $mention->length,
            ]);
        }
    }

    /**
     * @param  list<MentionedColleague>  $mentions
     * @return list<int> les comptes mentionnés, sans répétition
     */
    private function write(string $parent, int $parentId, #[\SensitiveParameter] string $content, array $mentions): array
    {
        if ($mentions === []) {
            return [];
        }

        /** @var array<int, string> $names */
        $names = User::query()
            ->whereKey(array_map(fn (MentionedColleague $mention): int => $mention->id, $mentions))
            ->pluck('name', 'id')
            ->all();
        $userIds = [];
        $tokens = array_map(fn (string $name): string => '@'.$name, $names);

        foreach ($this->text->accepted($content, $mentions, $tokens) as $mention) {
            Mention::query()->forceCreate([
                $parent => $parentId,
                'mentioned_user_id' => $mention->id,
                'mention_type' => MentionType::Internal,
                'offset' => $mention->offset,
                'length' => $mention->length,
            ]);
            $userIds[$mention->id] = $mention->id;
        }

        return array_values($userIds);
    }
}
