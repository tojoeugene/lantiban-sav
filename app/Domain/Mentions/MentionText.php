<?php

namespace App\Domain\Mentions;

/**
 * Règle de Q74 §4, sans base ni requête : une mention reste une mention si le
 * texte à sa place est exactement celui attendu (`@{nom}` d'un compte, ou le
 * texte d'un participant) et ne touche ni lettre, ni chiffre, ni `_`. Les positions sont en unités UTF-16, comme dans le navigateur.
 */
final class MentionText
{
    /**
     * Les mentions à enregistrer, par position. Deux mentions qui se
     * chevauchent : la première reçue seulement.
     *
     * @param  list<MentionedColleague>  $mentions
     * @param  array<int, string>  $tokens  texte attendu de chaque compte ou participant
     * @return list<MentionedColleague>
     */
    public function accepted(#[\SensitiveParameter] string $text, array $mentions, #[\SensitiveParameter] array $tokens): array
    {
        // Deux octets par unité UTF-16 : une position se lit sans compter les caractères.
        $units = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $count = intdiv(strlen($units), 2);
        $accepted = [];

        foreach ($mentions as $mention) {
            $token = $tokens[$mention->id] ?? null;

            if ($token === null || $mention->offset < 0 || $mention->length < 1
                || $mention->offset > $count || $mention->length > $count - $mention->offset) {
                continue;
            }

            $start = $mention->offset * 2;
            $end = ($mention->offset + $mention->length) * 2;

            if (substr($units, $start, $end - $start) !== mb_convert_encoding($token, 'UTF-16LE', 'UTF-8')
                || $this->touches('/[\p{L}\p{N}_]\z/u', substr($units, 0, $start))
                || $this->touches('/^[\p{L}\p{N}_]/u', substr($units, $end))
                || $this->overlaps($mention, $accepted)) {
                continue;
            }

            $accepted[] = $mention;
        }

        usort($accepted, fn (MentionedColleague $a, MentionedColleague $b): int => $a->offset <=> $b->offset);

        return $accepted;
    }

    /**
     * Vrai si le texte d'une de ces mentions, qui ne commence pas par `@`, en est
     * précédé : Telegram y lirait le nom d'utilisateur d'un autre compte (Q75).
     * Sans lire le texte attendu : un participant renommé entre-temps compte aussi.
     *
     * @param  list<MentionedColleague>  $mentions
     */
    public function namesAfterAt(#[\SensitiveParameter] string $text, array $mentions): bool
    {
        $units = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $at = mb_convert_encoding('@', 'UTF-16LE', 'UTF-8');
        $count = intdiv(strlen($units), 2);

        foreach ($mentions as $mention) {
            if ($mention->offset >= 1 && $mention->offset < $count
                && substr($units, ($mention->offset - 1) * 2, 2) === $at
                && substr($units, $mention->offset * 2, 2) !== $at) {
                return true;
            }
        }

        return false;
    }

    private function touches(string $pattern, #[\SensitiveParameter] string $units): bool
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
