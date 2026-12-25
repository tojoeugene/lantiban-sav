<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Mentions\Queries\MentionableColleagues;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Champs communs d'une note et d'un commentaire (Q64, Q74). Les droits de
 * l'auteur sont déjà contrôlés par la requête ; viennent ensuite le nombre de
 * mentions, leur forme, puis les comptes. Le texte, lui, ne refuse jamais :
 * `MentionText` décide de ce qui reste une mention. Toutes les erreurs des
 * mentions sont sous la clé `mentions`, sans dire quel cas s'applique.
 */
trait ValidatesMentions
{
    private const MENTION_LIMIT = 20;

    private const NO_ACCESS = "Ce collègue n'a pas accès à cet élément.";

    private const TOO_MANY = 'Mentionnez 20 collègues au plus.';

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
        $input = $this->input('mentions');

        if ($input === null || $input === []) {
            return;
        }

        if (is_array($input) && count($input) > self::MENTION_LIMIT) {
            $validator->errors()->add('mentions', self::TOO_MANY);

            return;
        }

        $mentions = $this->parseMentions($input);
        $author = $this->user();

        if ($mentions === null || ! $author instanceof User || ! app(MentionableColleagues::class)->allows(
            $author,
            $element,
            array_map(fn (MentionedColleague $mention): int => $mention->userId, $mentions),
        )) {
            $validator->errors()->add('mentions', self::NO_ACCESS);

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
     * Des entiers et rien d'autre : une chaîne, même de chiffres, est refusée.
     * `TrimStrings` retire un octet nul au bord d'une chaîne avant d'arriver ici.
     *
     * @return list<MentionedColleague>|null nul si la forme n'est pas la bonne
     */
    private function parseMentions(mixed $input): ?array
    {
        if (! is_array($input) || ! array_is_list($input)) {
            return null;
        }

        $mentions = [];

        foreach ($input as $entry) {
            if (! is_array($entry)) {
                return null;
            }

            $userId = $entry['user_id'] ?? null;
            $offset = $entry['offset'] ?? null;
            $length = $entry['length'] ?? null;

            if (! is_int($userId) || ! is_int($offset) || ! is_int($length) || $userId < 1 || $offset < 0 || $length < 1) {
                return null;
            }

            $mentions[] = new MentionedColleague($userId, $offset, $length);
        }

        return $mentions;
    }
}
