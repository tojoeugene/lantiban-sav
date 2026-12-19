<?php

namespace App\Domain\Customers\Queries;

use App\Domain\Customers\Models\Customer;

/**
 * Fiches proposées par le dialogue « Lier à un client » (Q54 §3) : au plus 20,
 * triées par nom, les 20 premières avant toute saisie.
 */
class SearchCustomers
{
    public const LIMIT = 20;

    /**
     * @return list<array{id: int, name: string, email: string|null}>
     */
    public function handle(mixed $text, int $limit = self::LIMIT): array
    {
        $text = is_string($text) ? trim($text) : '';

        $options = Customer::query()
            ->when($text !== '', fn ($query) => $query->whereRaw('name ILIKE ?', [ListCustomers::pattern($text)]))
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'email'])
            ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email])
            ->all();

        return array_values($options);
    }
}
