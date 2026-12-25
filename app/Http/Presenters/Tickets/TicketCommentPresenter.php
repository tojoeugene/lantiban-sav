<?php

namespace App\Http\Presenters\Tickets;

use App\Domain\Mentions\Models\Mention;
use App\Domain\Tickets\Models\TicketComment;
use Illuminate\Support\Collection;

/**
 * Commentaires d'un ticket tels que le frontend les reçoit (Q58 §1) : le texte
 * est renvoyé tel qu'enregistré, le frontend l'affiche en texte brut.
 */
class TicketCommentPresenter
{
    /**
     * @param  Collection<int, TicketComment>  $comments
     * @return list<array{id: int, author: string, body: string, mentions: list<array{offset: int, length: int}>, at: string}>
     */
    public function present(Collection $comments): array
    {
        return array_values($comments->map(fn (TicketComment $comment): array => [
            'id' => $comment->id,
            'author' => $comment->author->name,
            'body' => $comment->body,
            // Place des noms à distinguer, sans le compte mentionné (R18, Q74).
            'mentions' => array_values($comment->mentions
                ->map(fn (Mention $mention): array => ['offset' => $mention->offset, 'length' => $mention->length])
                ->all()),
            'at' => $comment->created_at->toIso8601ZuluString(),
        ])->all());
    }
}
