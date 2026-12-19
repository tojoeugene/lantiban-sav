<?php

namespace App\Domain\Messages;

use App\Domain\Messages\Enums\MessageType;
use finfo;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Fichier joint à une réponse (F07, Q48). Seul endroit qui connaît les types
 * envoyables : le type vient du contenu (`finfo`), jamais du nom ni du type
 * annoncé par le navigateur, et décide de l'envoi en photo ou en document.
 */
final readonly class OutgoingFile
{
    /**
     * Types acceptés, tels que le contenu les révèle (Q48 §3).
     *
     * @var list<string>
     */
    public const MIME_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'application/pdf',
        'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/vnd.ms-office',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/vnd.oasis.opendocument.presentation',
        'text/plain', 'text/csv',
        'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg',
        'video/mp4', 'video/quicktime',
    ];

    /** Images qui peuvent partir en photo (Q48 §4). @var list<string> */
    public const PHOTO_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Limite de Telegram pour une photo (10 Mo), comptée prudemment. */
    public const PHOTO_MAX_BYTES = 10_000_000;

    /** Largeur + hauteur d'une photo, en pixels. */
    public const PHOTO_MAX_DIMENSION_SUM = 10_000;

    /** Rapport entre le grand et le petit côté d'une photo. */
    public const PHOTO_MAX_RATIO = 20;

    /** Longueur d'une légende, en caractères. */
    public const CAPTION_MAX = 1024;

    /** Extensions proposées par le sélecteur de fichiers, à titre d'aide seulement. */
    public const ACCEPT_EXTENSIONS = [
        '.jpg', '.jpeg', '.png', '.webp', '.gif', '.pdf', '.doc', '.docx', '.xls', '.xlsx',
        '.ppt', '.pptx', '.odt', '.ods', '.odp', '.txt', '.csv', '.mp3', '.m4a', '.ogg', '.oga', '.mp4', '.mov',
    ];

    /**
     * Extensions admises en plus de celles que Symfony connaît pour un type lu dans le
     * contenu : un CSV se lit `text/plain`, un ancien document Office reste générique.
     *
     * @var array<string, list<string>>
     */
    private const EXTRA_EXTENSIONS = [
        'text/plain' => ['csv'],
        'application/vnd.ms-office' => ['doc', 'xls', 'ppt'],
    ];

    /**
     * @param  string  $path  chemin réel du fichier téléversé (temporaire)
     * @param  MessageType  $messageType  `Photo` ou `Document`
     */
    private function __construct(
        public string $path,
        public string $originalName,
        public string $mimeType,
        public int $size,
        public MessageType $messageType,
    ) {}

    /**
     * Lit le contenu du fichier : nul si son type n'est pas accepté.
     */
    public static function inspect(UploadedFile $file): ?self
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        if ($mime === false || ! in_array($mime, self::MIME_TYPES, true)) {
            return null;
        }

        $size = filesize($path);

        if ($size === false) {
            return null;
        }

        return new self(
            $path,
            self::safeName($file->getClientOriginalName(), $mime),
            $mime,
            $size,
            self::sendableAsPhoto($path, $mime, $size) ? MessageType::Photo : MessageType::Document,
        );
    }

    /**
     * Nom envoyé à Telegram et gardé en base (Q48 §4) : celui du client sans chemin, avec
     * toujours une extension cohérente avec le type lu dans le contenu. Une extension qui
     * n'est pas l'une de celles du type est remplacée par la première du type, pour qu'un
     * script ou un exécutable ne parte pas sous une extension de confiance. Le reste du
     * nettoyage (caractères de contrôle, guillemets) est celui de `Attachment::downloadName`.
     */
    private static function safeName(string $clientName, string $mime): string
    {
        $name = str_replace('\\', '/', $clientName);
        $name = substr($name, (int) strrpos('/'.$name, '/'));

        $allowed = [...MimeTypes::getDefault()->getExtensions($mime), ...(self::EXTRA_EXTENSIONS[$mime] ?? [])];
        $dot = strrpos($name, '.');
        $hasExtension = $dot !== false && preg_match('/^[A-Za-z0-9]{1,10}$/', substr($name, $dot + 1)) === 1;
        $base = $hasExtension ? substr($name, 0, (int) $dot) : $name;
        $extension = $hasExtension ? substr($name, (int) $dot + 1) : '';

        if (! $hasExtension || ! in_array(strtolower($extension), $allowed, true)) {
            $extension = $allowed[0] ?? '';
        }

        $base = rtrim($base, ' .');
        $base = $base === '' ? 'fichier' : $base;
        $suffix = $extension === '' ? '' : '.'.$extension;

        return mb_substr($base, 0, 255 - mb_strlen($suffix)).$suffix;
    }

    public static function acceptAttribute(): string
    {
        return implode(',', self::ACCEPT_EXTENSIONS);
    }

    private static function sendableAsPhoto(string $path, string $mime, int $size): bool
    {
        if (! in_array($mime, self::PHOTO_MIME_TYPES, true) || $size > self::PHOTO_MAX_BYTES) {
            return false;
        }

        $dimensions = @getimagesize($path);

        if ($dimensions === false) {
            return false;
        }

        [$width, $height] = $dimensions;

        return $width > 0
            && $height > 0
            && $width + $height <= self::PHOTO_MAX_DIMENSION_SUM
            && max($width, $height) / min($width, $height) <= self::PHOTO_MAX_RATIO;
    }
}
