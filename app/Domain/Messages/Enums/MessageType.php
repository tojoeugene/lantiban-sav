<?php

namespace App\Domain\Messages\Enums;

/**
 * Type d'un message : liste fermée (Q40 §1), exportée en TypeScript (AD-11).
 * `unsupported` couvre tout autre contenu (jeu, story, facture…).
 */
enum MessageType: string
{
    case Text = 'text';
    case Photo = 'photo';
    case Document = 'document';
    case Video = 'video';
    case Audio = 'audio';
    case Voice = 'voice';
    case VideoNote = 'video_note';
    case Animation = 'animation';
    case Sticker = 'sticker';
    case Location = 'location';
    case Venue = 'venue';
    case Contact = 'contact';
    case Poll = 'poll';
    case Dice = 'dice';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Texte',
            self::Photo => 'Photo',
            self::Document => 'Document',
            self::Video => 'Vidéo',
            self::Audio => 'Audio',
            self::Voice => 'Message vocal',
            self::VideoNote => 'Message vidéo',
            self::Animation => 'GIF',
            self::Sticker => 'Autocollant',
            self::Location => 'Position',
            self::Venue => 'Lieu',
            self::Contact => 'Contact',
            self::Poll => 'Sondage',
            self::Dice => 'Dé',
            self::Unsupported => 'Non pris en charge',
        };
    }

    /**
     * Un message de ce type porte un fichier Telegram, donc une pièce jointe
     * (Q40 §3).
     */
    public function hasFile(): bool
    {
        return match ($this) {
            self::Photo, self::Document, self::Video, self::Audio, self::Voice, self::VideoNote, self::Animation, self::Sticker => true,
            default => false,
        };
    }
}
