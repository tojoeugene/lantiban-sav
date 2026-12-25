<?php

namespace App\Domain\Tags\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tag interne (F13, Q66), partagé par toute l'entreprise. Aucun modèle d'élément
 * n'a de relation vers lui : les conversations et Telegram ne dépendent pas des
 * tags. La colonne `color` reste vide en V1.
 *
 * @property int $id
 * @property string $name
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $uses
 */
#[Fillable(['name'])]
class Tag extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
