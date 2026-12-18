<?php

namespace App\Domain\Messages\Models;

use App\Domain\Messages\Enums\AttachmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce jointe d'un message. La référence Telegram et le chemin de stockage ne
 * sortent jamais en JSON (INV-4).
 *
 * @property int $id
 * @property int $message_id
 * @property string|null $telegram_file_id
 * @property string|null $storage_path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property int|null $size
 * @property AttachmentStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Message $message
 */
#[UseFactory(AttachmentFactory::class)]
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = ['telegram_file_id', 'storage_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttachmentStatus::class,
            'size' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
