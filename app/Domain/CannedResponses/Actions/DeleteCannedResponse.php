<?php

namespace App\Domain\CannedResponses\Actions;

use App\Domain\CannedResponses\Models\CannedResponse;
use Illuminate\Support\Facades\DB;

/**
 * Supprime une réponse prédéfinie (F16). Les messages déjà envoyés portent leur
 * propre texte : aucun n'est touché.
 */
class DeleteCannedResponse
{
    public function handle(CannedResponse $response): void
    {
        DB::transaction(function () use ($response): void {
            $response->delete();
        });
    }
}
