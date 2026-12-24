<?php

namespace App\Domain\Messages\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Enums\AttachmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\Mime\MimeTypes;

/**
 * Pièce jointe d'un message. La référence Telegram, le chemin de stockage et
 * le message d'erreur ne sortent jamais en JSON (INV-4).
 *
 * @property int $id
 * @property int $message_id
 * @property string|null $telegram_file_id
 * @property string|null $storage_path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property int|null $size
 * @property AttachmentStatus $status
 * @property string|null $error_message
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
     * Seuls ces contenus s'affichent en aperçu ; tout autre type, SVG et HTML
     * compris, se télécharge seulement (Q47 §4).
     *
     * @var list<string>
     */
    public const PREVIEW_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * @var list<string>
     */
    protected $hidden = ['telegram_file_id', 'storage_path', 'error_message'];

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

    /**
     * Pièces jointes des messages que l'utilisateur peut lire : ceux de ses
     * conversations et ceux liés à un ticket visible (R17, Q60), selon
     * `Message::visibleTo`, seule source de l'accès (INV-1, Q47 §6).
     *
     * @param  Builder<Attachment>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, ?Perimeter $perimeter = null): void
    {
        $query->whereIn('attachments.message_id', Message::query()->visibleTo($user, $perimeter)->select('messages.id'));
    }

    /**
     * Fichier stocké dont le contenu est une image de l'aperçu (Q47 §4).
     */
    public function isPreviewable(): bool
    {
        return $this->status === AttachmentStatus::Stored
            && in_array($this->mime_type, self::PREVIEW_MIME_TYPES, true);
    }

    /**
     * Limite de taille d'un fichier récupéré, en Mo (Q47 §3).
     */
    public static function maxSizeMb(): int
    {
        return max(1, (int) config('sav.attachments.max_size_mb'));
    }

    /**
     * Limite de taille d'un fichier récupéré, en octets (1 Mo = 1 048 576).
     */
    public static function maxBytes(): int
    {
        return self::maxSizeMb() * 1_048_576;
    }

    /**
     * Nom du fichier téléchargé (Q47 §6) : celui d'origine, sans chemin, sans
     * caractère de contrôle ni de format (surcharges bidirectionnelles qui
     * déguisent une extension) ni guillemet ; sinon « fichier-{id} » suivi de
     * l'extension de son type.
     */
    public function downloadName(): string
    {
        $name = str_replace('\\', '/', (string) $this->original_name);
        $name = substr($name, (int) strrpos('/'.$name, '/'));
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}"]/u', '', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name), ' .');
        $name = self::truncateName($name, 150);

        if ($name !== '') {
            return $name;
        }

        $extension = $this->mime_type === null ? null : (MimeTypes::getDefault()->getExtensions($this->mime_type)[0] ?? null);

        return "fichier-{$this->id}".($extension === null ? '' : ".{$extension}");
    }

    /**
     * Raccourcit un nom trop long en gardant sa dernière extension : on coupe
     * le début du nom, pas la fin.
     */
    private static function truncateName(string $name, int $max): string
    {
        if (mb_strlen($name) <= $max) {
            return $name;
        }

        $extension = preg_match('/\.[\p{L}\p{N}]{1,10}$/u', $name, $match) === 1 ? $match[0] : '';
        $stem = rtrim(mb_substr($name, 0, $max - mb_strlen($extension)), ' .');

        return $stem.$extension;
    }

    /**
     * Nom de repli ASCII de l'en-tête `Content-Disposition` : translittéré, puis
     * tout caractère hors de 0x20-0x7e, et `/`, `\`, `%`, `"`, remplacé par `_`.
     * `Str::ascii` seul peut produire `/` (« ½ » donne `1/2`), que Symfony refuse.
     */
    public function downloadFallbackName(): string
    {
        return (string) preg_replace('/[^\x20-\x7e]|[\/\\\\%"]/', '_', Str::ascii($this->downloadName()));
    }

    /**
     * En-tête `Content-Disposition` complet, fabriqué ici pour que le nom ne
     * puisse pas faire échouer la réponse.
     *
     * @param  'attachment'|'inline'  $type
     */
    public function contentDisposition(string $type): string
    {
        return HeaderUtils::makeDisposition($type, $this->downloadName(), $this->downloadFallbackName());
    }
}
