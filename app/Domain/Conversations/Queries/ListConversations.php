<?php

namespace App\Domain\Conversations\Queries;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des conversations du périmètre de l'utilisateur (F06, R27, Q43, Q44) :
 * une page de 50, du dernier message le plus récent au plus ancien. Le nombre
 * de requêtes ne dépend pas du nombre de lignes.
 */
class ListConversations
{
    public const PER_PAGE = 50;

    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function handle(User $user, ConversationFilters $filters, ?Perimeter $perimeter = null): LengthAwarePaginator
    {
        // Dernier message vu du client : jamais une note (R27, Q44 §1).
        $lastMessageId = Message::query()
            ->withoutNotes()
            ->timeline()
            ->select('messages.id')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->limit(1);

        $query = Conversation::query()
            ->visibleTo($user, $perimeter)
            ->select('conversations.*')
            ->selectSub($lastMessageId, 'last_message_id');

        if ($filters->kind !== null) {
            $chatTypes = array_map(fn ($type): string => $type->value, $filters->kind->chatTypes());
            $query->whereHas('chat', fn (Builder $chat) => $chat->whereIn('type', $chatTypes));
        }

        if ($filters->teamId !== null) {
            $query->where('conversations.team_id', $filters->teamId);
        }

        if ($filters->agentId !== null) {
            $query->where('conversations.assigned_user_id', $filters->agentId);
        }

        if ($filters->unassigned) {
            $query->open()->whereNull('conversations.assigned_user_id');
        }

        $page = $query
            ->orderByRaw('conversations.last_message_at DESC NULLS LAST')
            ->orderByRaw('(conversations.unread_count > 0) DESC')
            ->orderByDesc('conversations.id')
            ->with(['chat.participant', 'team:id,name', 'assignedUser:id,name'])
            ->paginate(self::PER_PAGE)
            ->appends($filters->toQuery());

        $ids = $page->getCollection()
            ->map(fn (Conversation $conversation): mixed => $conversation->getAttribute('last_message_id'))
            ->filter()
            ->values()
            ->all();

        $messages = $ids === []
            ? collect()
            : Message::query()->whereIn('id', $ids)->get(['id', 'conversation_id', 'message_type', 'content'])->keyBy('id');

        foreach ($page->getCollection() as $conversation) {
            $conversation->setRelation('lastMessage', $messages->get($conversation->getAttribute('last_message_id')));
        }

        return $page;
    }

    /**
     * Contenu des menus « Équipe » et « Agent » (Q44 §5) : les équipes du
     * périmètre (toutes avec l'accès global) et leurs membres.
     *
     * @return array{teams: list<array{id: int, name: string}>, agents: list<array{id: int, name: string}>}
     */
    public function filterOptions(User $user, ?Perimeter $perimeter = null): array
    {
        $perimeter ??= Perimeter::for($user);
        $global = $perimeter->globalFor(Permission::ConversationsViewAll);
        $teamIds = $perimeter->teamIds();

        $teams = Team::query()
            ->when(! $global, fn (Builder $query) => $query->whereIn('id', $teamIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $agents = User::query()
            ->whereHas('teams', fn (Builder $team) => $global ? $team : $team->whereIn('teams.id', $teamIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'teams' => array_values($teams->map(fn (Team $team): array => ['id' => $team->id, 'name' => $team->name])->all()),
            'agents' => array_values($agents->map(fn (User $agent): array => ['id' => $agent->id, 'name' => $agent->name])->all()),
        ];
    }
}
