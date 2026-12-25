<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Mentions\MentionText;
use App\Domain\Mentions\Queries\MentionableColleagues;
use App\Domain\Mentions\Queries\MentionableParticipants;
use App\Domain\Telegram\Models\TelegramChat;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Mentions d'une note, d'un commentaire (Q64, Q74) ou d'une réponse (Q65, Q75).
 * Les droits de l'auteur sont déjà contrôlés par la requête ; viennent ensuite
 * le nombre de mentions, leur forme, puis les comptes ou les participants. Le
 * texte, lui, ne refuse jamais : `MentionText` décide de ce qui reste une
 * mention. Toutes les erreurs des mentions sont sous la clé `mentions`, sans
 * dire quel cas s'applique.
 */
trait ValidatesMentions
{
    private const MENTION_LIMIT = 20;

    private const NO_ACCESS = "Ce collègue n'a pas accès à cet élément.";

    private const TOO_MANY = 'Mentionnez 20 collègues au plus.';

    private const PARTICIPANT_GONE = 'Ce participant ne fait plus partie du groupe.';

    private const TOO_MANY_PARTICIPANTS = 'Mentionnez 20 participants au plus.';

    private const AT_BEFORE_NAME = 'Retirez le « @ » placé devant le nom mentionné.';

    /** @var list<MentionedColleague> */
    private array $mentions = [];

    /**
     * PostgreSQL refuse l'octet nul et l'UTF-8 invalide : une erreur de saisie,
     * pas un 500.
     */
    protected function readableText(string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message): void {
            if (is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8'))) {
                $fail($message);
            }
        };
    }

    protected function checkMentions(Validator $validator, Model $element): void
    {
        $author = $this->user();

        $this->checkMentionList(
            $validator,
            'user_id',
            false,
            self::TOO_MANY,
            self::NO_ACCESS,
            fn (array $ids): bool => $author instanceof User && app(MentionableColleagues::class)->allows($author, $element, $ids),
        );
    }

    /**
     * Mentions d'une réponse. Avec un fichier, la requête est un `FormData` : les
     * nombres y arrivent en chaînes de chiffres.
     */
    protected function checkParticipantMentions(Validator $validator, TelegramChat $chat): void
    {
        $this->checkMentionList(
            $validator,
            'participant_id',
            true,
            self::TOO_MANY_PARTICIPANTS,
            self::PARTICIPANT_GONE,
            fn (array $ids): bool => app(MentionableParticipants::class)->allows($chat, $ids),
        );

        // Après les participants : un « @ » tapé devant un nom désignerait un autre compte.
        $content = $this->input('content');

        if (is_string($content) && app(MentionText::class)->namesAfterAt($content, $this->mentions)) {
            $validator->errors()->add('mentions', self::AT_BEFORE_NAME);
        }
    }

    /**
     * @param  Closure(list<int>): bool  $allows
     */
    private function checkMentionList(Validator $validator, string $key, bool $digitStrings, string $tooMany, string $refusal, Closure $allows): void
    {
        $input = $this->input('mentions');

        if ($input === null || $input === []) {
            return;
        }

        if (is_array($input) && count($input) > self::MENTION_LIMIT) {
            $validator->errors()->add('mentions', $tooMany);

            return;
        }

        $mentions = $this->parseMentions($input, $key, $digitStrings);

        if ($mentions === null || ! $allows(array_map(fn (MentionedColleague $mention): int => $mention->id, $mentions))) {
            $validator->errors()->add('mentions', $refusal);

            return;
        }

        $this->mentions = $mentions;
    }

    /**
     * @return list<MentionedColleague>
     */
    public function mentions(): array
    {
        return $this->mentions;
    }

    /**
     * Des entiers et rien d'autre : une chaîne, même de chiffres, est refusée
     * (`TrimStrings` retire un octet nul au bord d'une chaîne avant d'arriver
     * ici), sauf avec `$digitStrings`, pour 1 à 15 chiffres.
     *
     * @return list<MentionedColleague>|null nul si la forme n'est pas la bonne
     */
    private function parseMentions(mixed $input, string $key, bool $digitStrings): ?array
    {
        if (! is_array($input) || ! array_is_list($input)) {
            return null;
        }

        $mentions = [];

        foreach ($input as $entry) {
            if (! is_array($entry)) {
                return null;
            }

            $values = [$entry[$key] ?? null, $entry['offset'] ?? null, $entry['length'] ?? null];

            if ($digitStrings) {
                $values = array_map(
                    fn (mixed $value): mixed => is_string($value) && preg_match('/^\d{1,15}\z/', $value) === 1 ? (int) $value : $value,
                    $values,
                );
            }

            [$id, $offset, $length] = $values;

            if (! is_int($id) || ! is_int($offset) || ! is_int($length) || $id < 1 || $offset < 0 || $length < 1) {
                return null;
            }

            $mentions[] = new MentionedColleague($id, $offset, $length);
        }

        return $mentions;
    }
}
