<?php

namespace App\Domain\Mentions\Actions;

use App\Domain\Mentions\Enums\MentionType;
use App\Domain\Mentions\Models\Mention;

/**
 * Entités `text_mention` d'une réponse (R18, Q65, Q75), reconstruites à partir
 * du texte et des mentions enregistrés, sans lire le nom actuel de personne :
 * une relance envoie les mêmes. Un `@nom_utilisateur` est reconnu par Telegram
 * et n'a pas d'entité.
 */
class TelegramEntities
{
    /**
     * @param  iterable<Mention>  $mentions  les autres natures sont ignorées (INV-2)
     * @return list<array{type: string, offset: int, length: int, user: array{id: int, is_bot: bool, first_name: string}}>
     */
    public function handle(#[\SensitiveParameter] ?string $content, iterable $mentions): array
    {
        $units = mb_convert_encoding((string) $content, 'UTF-16LE', 'UTF-8');
        $entities = [];

        foreach ($mentions as $mention) {
            if ($mention->mention_type !== MentionType::Telegram || $mention->mentioned_telegram_user_id === null) {
                continue;
            }

            $name = mb_convert_encoding(substr($units, $mention->offset * 2, $mention->length * 2), 'UTF-8', 'UTF-16LE');

            if ($name === '' || str_starts_with($name, '@')) {
                continue;
            }

            $entities[] = [
                'type' => 'text_mention',
                'offset' => $mention->offset,
                'length' => $mention->length,
                'user' => ['id' => $mention->mentioned_telegram_user_id, 'is_bot' => false, 'first_name' => $name],
            ];
        }

        usort($entities, fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);

        return $entities;
    }
}
