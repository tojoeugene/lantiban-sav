<?php

namespace App\Domain\Tags\Queries;

use App\Domain\Tags\Models\Tag;
use Illuminate\Database\Eloquent\Model;

/**
 * Tags d'un élément (F13), triés par nom sans tenir compte de la casse.
 * L'appelant a déjà résolu un élément visible (INV-1).
 */
class ElementTags
{
    /**
     * @return list<array{id: int, name: string}>
     */
    public function handle(Model $element): array
    {
        return array_values(Tag::query()
            ->join('taggables', 'taggables.tag_id', '=', 'tags.id')
            ->where('taggables.taggable_type', $element->getMorphClass())
            ->where('taggables.taggable_id', $element->getKey())
            ->orderByRaw('lower(tags.name)')
            ->orderBy('tags.id')
            ->get(['tags.id', 'tags.name'])
            ->map(fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name])
            ->all());
    }
}
