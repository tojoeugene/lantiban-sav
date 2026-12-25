<?php

namespace App\Domain\Tags\Queries;

use App\Domain\Tags\Models\Tag;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tous les tags, triés par nom sans tenir compte de la casse (Q66).
 */
class ListTags
{
    /**
     * Choix du menu « + Tag » et du dialogue « Nouveau ticket ».
     *
     * @return list<array{id: int, name: string}>
     */
    public function options(): array
    {
        return array_values($this->byName()
            ->get(['tags.id', 'tags.name'])
            ->map(fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name])
            ->all());
    }

    /**
     * Écran `/admin/tags` : le nombre d'utilisations couvre toute l'entreprise,
     * hors périmètre compris (Q76).
     *
     * @return list<array{id: int, name: string, uses: int}>
     */
    public function withUses(): array
    {
        return array_values($this->byName()
            ->leftJoin('taggables', 'taggables.tag_id', '=', 'tags.id')
            ->groupBy('tags.id')
            ->select(['tags.id', 'tags.name'])
            ->selectRaw('count(taggables.tag_id) as uses')
            ->get()
            ->map(fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name, 'uses' => (int) $tag->uses])
            ->all());
    }

    /**
     * @return Builder<Tag>
     */
    private function byName(): Builder
    {
        return Tag::query()->orderByRaw('lower(tags.name)')->orderBy('tags.id');
    }
}
