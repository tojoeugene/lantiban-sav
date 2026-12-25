<?php

namespace App\Domain\Messages\Queries;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Message;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fil d'une conversation (F06, Q43, Q44) : les 50 derniers messages, puis 50
 * de plus à chaque bloc demandé, du plus ancien au plus récent. Notes
 * internes comprises : le fil les montre à qui lit la conversation (R17). Il
 * remonte de 20 blocs au plus, soit 1 000 messages (Q44 §7) ; au plafond, plus
 * de bloc précédent à proposer.
 */
class ConversationThread
{
    public const BLOCK_SIZE = 50;

    public const MAX_BLOCKS = 20;

    /**
     * @return array{messages: Collection<int, Message>, hasPrevious: bool}
     */
    public function handle(User $user, Conversation $conversation, int $blocks, ?Perimeter $perimeter = null): array
    {
        $blocks = max(1, min($blocks, self::MAX_BLOCKS));
        $limit = self::BLOCK_SIZE * $blocks;

        $newestFirst = Message::query()
            ->inVisibleConversations($user, $perimeter)
            ->where('messages.conversation_id', $conversation->id)
            ->timeline()
            ->with([
                'sender',
                'senderUser:id,name',
                'replyTo.sender',
                'replyTo.senderUser:id,name',
                'attachments',
                'mentions',
            ])
            ->limit($limit + 1)
            ->get();

        return [
            'messages' => $newestFirst->take($limit)->reverse()->values(),
            'hasPrevious' => $blocks < self::MAX_BLOCKS && $newestFirst->count() > $limit,
        ];
    }
}
