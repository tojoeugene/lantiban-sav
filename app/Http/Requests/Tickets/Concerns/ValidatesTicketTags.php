<?php

namespace App\Http\Requests\Tickets\Concerns;

use App\Domain\Tags\Actions\AttachTags;
use App\Domain\Tags\Models\Tag;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Tags choisis à la création d'un ticket (F13, Q76) : facultatifs, mais chacun
 * doit exister. Refusé ici, avant la transaction, pour ne rien enregistrer ni
 * consommer de numéro. Un même tag envoyé deux fois ne compte qu'une fois.
 */
trait ValidatesTicketTags
{
    /**
     * Qui n'a pas `tags.apply` peut créer un ticket, mais sans tags (INV-1).
     */
    protected function mayApplyRequestedTags(): bool
    {
        return in_array($this->input('tag_ids'), [null, []], true)
            || Gate::forUser($this->user())->allows('tags.apply');
    }

    protected function validateTagIds(Validator $validator): void
    {
        $raw = $this->input('tag_ids');

        if ($raw === null) {
            return;
        }

        if (! is_array($raw)) {
            $validator->errors()->add('tag_ids', AttachTags::UNKNOWN);

            return;
        }

        foreach ($raw as $value) {
            if (! (is_int($value) && $value > 0) && ! (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1)) {
                $validator->errors()->add('tag_ids', AttachTags::UNKNOWN);

                return;
            }
        }

        $ids = $this->tagIds();

        if ($ids !== [] && Tag::query()->whereKey($ids)->count() !== count($ids)) {
            $validator->errors()->add('tag_ids', AttachTags::UNKNOWN);
        }
    }

    /**
     * @return list<int>
     */
    public function tagIds(): array
    {
        return array_values(array_unique(array_map('intval', array_values((array) $this->input('tag_ids', [])))));
    }
}
