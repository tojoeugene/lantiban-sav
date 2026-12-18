<?php

namespace App\Domain\Telegram\Models;

use App\Domain\Telegram\Enums\ChatMemberStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TelegramChatMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Présence d'un participant dans un chat (le bot compris) : statut Telegram et
 * dates Telegram de l'arrivée et du départ (Q34, Q39). Une ligne par couple
 * chat + participant ; pas d'horodatages propres (docs/04).
 *
 * @property int $id
 * @property int $telegram_chat_id
 * @property int $telegram_participant_id
 * @property ChatMemberStatus|null $status
 * @property CarbonImmutable|null $joined_at
 * @property CarbonImmutable|null $left_at
 * @property-read TelegramChat $chat
 * @property-read TelegramParticipant $participant
 */
#[Fillable(['telegram_chat_id', 'telegram_participant_id', 'status', 'joined_at', 'left_at'])]
#[UseFactory(TelegramChatMemberFactory::class)]
class TelegramChatMember extends Model
{
    /** @use HasFactory<TelegramChatMemberFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChatMemberStatus::class,
            'joined_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TelegramChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegramChat::class, 'telegram_chat_id');
    }

    /**
     * @return BelongsTo<TelegramParticipant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(TelegramParticipant::class, 'telegram_participant_id');
    }
}
