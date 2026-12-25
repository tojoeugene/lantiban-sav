<?php

namespace App\Domain\Tags\Actions;

use App\Domain\Tags\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crée ou renomme un tag (F13, Q66). Le nom est unique sans tenir compte de la
 * casse : un même nom enregistré entre la vérification et l'écriture est refusé
 * comme un nom déjà pris.
 */
class SaveTag
{
    public const TAKEN = 'Ce tag existe déjà.';

    /**
     * @param  Tag|null  $tag  nul pour une création
     *
     * @throws ValidationException
     */
    public function handle(?Tag $tag, string $name): Tag
    {
        try {
            return DB::transaction(function () use ($tag, $name): Tag {
                $tag ??= new Tag;
                $tag->fill(['name' => $name])->save();

                return $tag;
            });
        } catch (UniqueConstraintViolationException) {
            // Hors de la transaction : PostgreSQL l'a déjà annulée.
            throw ValidationException::withMessages(['name' => self::TAKEN]);
        }
    }
}
