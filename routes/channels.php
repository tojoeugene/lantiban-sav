<?php

use App\Broadcasting\ConversationChannel;
use App\Broadcasting\TeamConversationsChannel;
use App\Broadcasting\TeamTicketsChannel;
use App\Broadcasting\UnroutedConversationsChannel;
use App\Broadcasting\UserChannel;
use Illuminate\Support\Facades\Broadcast;

// Canaux privés du temps réel (Q49 §1, §13) : permission et périmètre (R17),
// jamais un nom de rôle. Les noms se construisent dans `App\Domain\Realtime\Channels`.
Broadcast::channel('user.{id}', UserChannel::class);
Broadcast::channel('conversation.{conversation}', ConversationChannel::class);
Broadcast::channel('team.{team}.conversations', TeamConversationsChannel::class);
Broadcast::channel('conversations.unrouted', UnroutedConversationsChannel::class);
Broadcast::channel('team.{team}.tickets', TeamTicketsChannel::class);
