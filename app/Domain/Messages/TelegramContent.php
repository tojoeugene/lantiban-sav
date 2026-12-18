<?php

namespace App\Domain\Messages;

use App\Domain\Messages\Enums\MessageType;

/**
 * Lecture du contenu d'un objet `message` de Telegram : type, contenu et
 * référence du fichier (Q40). Fonctions pures sur le tableau décodé ; rien
 * n'est écrit, téléchargé ni journalisé.
 */
final class TelegramContent
{
    /**
     * Clés qui donnent le type, dans l'ordre de priorité : l'animation vient
     * avant le document que Telegram y joint, le lieu avant sa position
     * (Q40 §1).
     *
     * @var list<string>
     */
    private const TYPE_KEYS = [
        'animation', 'photo', 'video', 'video_note', 'voice', 'audio', 'document', 'sticker',
        'venue', 'location', 'contact', 'poll', 'dice',
    ];

    /**
     * @param  array<string, mixed>  $message
     */
    public static function type(array $message): MessageType
    {
        if (is_string($message['text'] ?? null)) {
            return MessageType::Text;
        }

        foreach (self::TYPE_KEYS as $key) {
            if (array_key_exists($key, $message)) {
                return MessageType::from($key);
            }
        }

        return MessageType::Unsupported;
    }

    /**
     * Le texte, sinon la légende, sinon rien (Q40 §2).
     *
     * @param  array<string, mixed>  $message
     */
    public static function content(array $message): ?string
    {
        $text = $message['text'] ?? null;

        if (is_string($text)) {
            return $text;
        }

        $caption = $message['caption'] ?? null;

        return is_string($caption) ? $caption : null;
    }

    /**
     * Référence du fichier d'un message : pour une photo, la plus grande taille
     * utilisable (largeur × hauteur ; la dernière en cas d'égalité). Nul sans
     * `file_id` : aucune pièce jointe n'est alors créée (Q40 §3).
     *
     * @param  array<string, mixed>  $message
     * @return array{telegram_file_id: string, original_name: string|null, mime_type: string|null, size: int|null}|null
     */
    public static function file(array $message, MessageType $type): ?array
    {
        if (! $type->hasFile()) {
            return null;
        }

        $object = $message[$type->value] ?? null;

        if (! is_array($object)) {
            return null;
        }

        if ($type === MessageType::Photo) {
            $object = self::largestPhotoSize($object);
        }

        if ($object === null || ! is_string($object['file_id'] ?? null)) {
            return null;
        }

        $name = $object['file_name'] ?? null;
        $mime = $object['mime_type'] ?? null;
        $size = $object['file_size'] ?? null;

        return [
            'telegram_file_id' => $object['file_id'],
            'original_name' => is_string($name) ? $name : null,
            'mime_type' => is_string($mime) ? $mime : null,
            'size' => is_int($size) ? $size : null,
        ];
    }

    /**
     * @param  array<mixed>  $sizes
     * @return array<string, mixed>|null
     */
    private static function largestPhotoSize(array $sizes): ?array
    {
        $largest = null;
        $largestArea = -1;

        foreach ($sizes as $size) {
            // Une taille sans identifiant de fichier est inutilisable : une
            // plus petite, utilisable, l'emporte.
            if (! is_array($size) || ! is_string($size['file_id'] ?? null)) {
                continue;
            }

            $width = $size['width'] ?? null;
            $height = $size['height'] ?? null;
            $area = is_int($width) && is_int($height) ? $width * $height : 0;

            if ($area >= $largestArea) {
                $largest = $size;
                $largestArea = $area;
            }
        }

        return $largest;
    }
}
