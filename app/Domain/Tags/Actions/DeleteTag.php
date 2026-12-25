<?php

namespace App\Domain\Tags\Actions;

use App\Domain\Tags\Models\Tag;
use Illuminate\Support\Facades\DB;

/**
 * Supprime un tag (F13, Q66) : la base retire ses liens, aucun élément n'est
 * supprimé, aucune ligne d'historique n'est écrite et les lignes passées gardent
 * le nom.
 */
class DeleteTag
{
    public function handle(Tag $tag): void
    {
        DB::transaction(function () use ($tag): void {
            $tag->delete();
        });
    }
}
