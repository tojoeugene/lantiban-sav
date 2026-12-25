<?php

namespace App\Domain\CannedResponses\Queries;

use App\Domain\CannedResponses\Models\CannedResponse;

/**
 * Toutes les réponses prédéfinies, triées par titre sans tenir compte de la
 * casse (Q67) : la même liste pour l'écran de gestion et le menu du composeur.
 * L'appelant a déjà vérifié le droit de la lire (INV-1).
 */
class ListCannedResponses
{
    /**
     * @return list<array{id: int, title: string, content: string}>
     */
    public function handle(): array
    {
        return array_values(CannedResponse::query()
            ->orderByRaw('lower(title)')
            ->orderBy('id')
            ->get(['id', 'title', 'content'])
            ->map(fn (CannedResponse $response): array => [
                'id' => $response->id,
                'title' => $response->title,
                'content' => $response->content,
            ])
            ->all());
    }
}
