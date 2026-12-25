<?php

namespace App\Domain\CannedResponses\Actions;

use App\Domain\CannedResponses\Models\CannedResponse;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crée ou modifie une réponse prédéfinie (F16, Q67). À la modification, le
 * créateur reste et l'utilisateur devient le dernier auteur. Ni ligne
 * d'historique ni événement : ces textes ne sont pas des éléments suivis.
 */
class SaveCannedResponse
{
    /**
     * @param  CannedResponse|null  $response  nul pour une création
     */
    public function handle(User $user, ?CannedResponse $response, string $title, string $content): CannedResponse
    {
        return DB::transaction(function () use ($user, $response, $title, $content): CannedResponse {
            $author = $response === null ? ['created_by' => $user->id] : ['updated_by' => $user->id];
            $response ??= new CannedResponse;
            $response->fill(['title' => $title, 'content' => $content, ...$author])->save();

            return $response;
        });
    }
}
