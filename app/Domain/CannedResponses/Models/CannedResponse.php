<?php

namespace App\Domain\CannedResponses\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Réponse prédéfinie (F16, Q14, Q67) : un texte réutilisable, partagé par toute
 * l'entreprise. Son auteur et son dernier auteur sont gardés, jamais affichés
 * (Q77).
 *
 * @property int $id
 * @property string $title
 * @property string $content
 * @property int $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['title', 'content', 'created_by', 'updated_by'])]
class CannedResponse extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
