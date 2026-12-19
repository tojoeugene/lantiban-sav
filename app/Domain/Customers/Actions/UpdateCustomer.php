<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Modifie une fiche client (F12, Q50). L'historique porte les noms des champs
 * changés, jamais leurs valeurs ; une modification sans changement n'écrit
 * rien (Q54 §7).
 */
class UpdateCustomer
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array{name: string, email?: string|null, phone?: string|null, notes?: string|null}  $fields
     */
    public function handle(User $user, Customer $customer, array $fields): Customer
    {
        return DB::transaction(function () use ($user, $customer, $fields): Customer {
            $customer->fill($fields);
            $changed = array_keys($customer->getDirty());

            if ($changed === []) {
                return $customer;
            }

            $customer->save();
            $this->activity->record($user, ActivityAction::CustomerUpdated, $customer, ['fields' => $changed]);

            return $customer;
        });
    }
}
