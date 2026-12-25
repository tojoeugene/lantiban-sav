<?php

namespace App\Domain\Mentions\Models;

use App\Domain\Mentions\Enums\MentionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Mention enregistrée dans une note, un commentaire ou une réponse (R18, Q64,
 * Q65). `offset` et `length` sont en unités UTF-16. Écrite par `RecordMentions`
 * seulement.
 *
 * @property int $id
 * @property int|null $message_id
 * @property int|null $ticket_comment_id
 * @property int|null $mentioned_user_id
 * @property int|null $mentioned_telegram_user_id
 * @property MentionType $mention_type
 * @property int $offset
 * @property int $length
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Mention extends Model
{
    protected $table = 'message_mentions';

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mention_type' => MentionType::class,
            'mentioned_telegram_user_id' => 'integer',
            'offset' => 'integer',
            'length' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
