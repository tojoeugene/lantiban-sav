<?php

namespace App\Domain\Mentions;

use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Str;

/**
 * Texte inséré pour mentionner un participant (Q65, Q75 §2) : `@nom_utilisateur`
 * quand il est connu, sinon son nom, sans `@` (Telegram y lirait le nom
 * d'utilisateur d'un autre compte).
 */
class ParticipantToken
{
    private const NO_VISIBLE_NAME = 'Participant';

    public function for(TelegramParticipant $participant): string
    {
        $username = (string) $participant->username;

        return $username !== '' ? '@'.$username : $this->name($participant);
    }

    /**
     * Prénom et nom sur une ligne, les espaces ramenés à un seul ; « Participant »
     * sans nom visible. Les bords sont rognés comme par `TrimStrings`, pour que
     * le texte enregistré soit bien celui-ci.
     */
    public function name(TelegramParticipant $participant): string
    {
        $name = str_replace('@', '', $participant->first_name.' '.$participant->last_name);
        $name = Str::trim((string) preg_replace('/[\s\p{Z}\x{0085}]+/u', ' ', $name));

        return $name !== '' ? $name : self::NO_VISIBLE_NAME;
    }
}
