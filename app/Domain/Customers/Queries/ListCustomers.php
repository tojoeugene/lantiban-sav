<?php

namespace App\Domain\Customers\Queries;

use App\Domain\Customers\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Liste des fiches clients (F12, Q50 §5, Q54 §2) : 50 par page, triées par nom
 * sans tenir compte de la casse puis par ordre de création, avec le nombre
 * d'identités liées. Le filtre « Nom » cherche une partie du nom.
 */
class ListCustomers
{
    public const PER_PAGE = 50;

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    public function handle(?string $name): LengthAwarePaginator
    {
        return Customer::query()
            ->withCount('participants')
            ->when($name !== null && $name !== '', fn ($query) => $query->whereRaw('name ILIKE ?', [self::pattern((string) $name)]))
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Motif « contient » : `%`, `_` et `\` saisis sont des caractères, pas des jokers.
     */
    public static function pattern(string $text): string
    {
        return '%'.addcslashes($text, '\\%_').'%';
    }
}
