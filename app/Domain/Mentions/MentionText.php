<?php

namespace App\Domain\Mentions;

/**
 * Règle de Q74 §4, sans base ni requête : une mention reste une mention si le
 * texte à sa place est exactement `@{nom}` et ne touche ni lettre, ni chiffre,
 * ni `_`. Les positions sont en unités UTF-16, comme dans le navigateur.
 */
final class MentionText
{
    /**
     * Les mentions à enregistrer, par position. Deux mentions qui se
     * chevauchent : la première reçue seulement.
     *
     * @param  list<MentionedColleague>  $mentions
     * @param  array<int, string>  $names  nom actuel de chaque compte
     * @return list<MentionedColleague>
     */
    public function accepted(string $text, array $mentions, array $names): array
    {
        // Deux octets par unité UTF-16 : une position se lit sans compter les caractères.
        $units = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $count = intdiv(strlen($units), 2);
        $accepted = [];

        foreach ($mentions as $mention) {
            $name = $names[$mention->userId] ?? null;

            if ($name === null || $mention->offset < 0 || $mention->length < 1
                || $mention->offset > $count || $mention->length > $count - $mention->offset) {
                continue;
            }

            $start = $mention->offset * 2;
            $end = ($mention->offset + $mention->length) * 2;

            if (substr($units, $start, $end - $start) !== mb_convert_encoding('@'.$name, 'UTF-16LE', 'UTF-8')
                || $this->touches('/[\p{L}\p{N}_]$/u', substr($units, 0, $start))
                || $this->touches('/^[\p{L}\p{N}_]/u', substr($units, $end))
                || $this->overlaps($mention, $accepted)) {
                continue;
            }

            $accepted[] = $mention;
        }

        usort($accepted, fn (MentionedColleague $a, MentionedColleague $b): int => $a->offset <=> $b->offset);

        return $accepted;
    }

    private function touches(string $pattern, string $units): bool
    {
        return preg_match($pattern, mb_convert_encoding($units, 'UTF-8', 'UTF-16LE')) === 1;
    }

    /**
     * @param  list<MentionedColleague>  $accepted
     */
    private function overlaps(MentionedColleague $mention, array $accepted): bool
    {
        foreach ($accepted as $other) {
            if ($mention->offset < $other->offset + $other->length && $other->offset < $mention->offset + $mention->length) {
                return true;
            }
        }

        return false;
    }
}
