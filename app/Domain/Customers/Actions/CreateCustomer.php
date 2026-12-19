<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

/**
 * Crée une fiche client (F12, Q50). Avec `$link`, la fiche et le lien vers
 * l'identité s'enregistrent dans la même transaction : `customer.created` puis
 * `customer.identity_linked` (Q54 §7). Rien d'autre n'est créé.
 */
class CreateCustomer
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly LinkIdentity $linkIdentity,
    ) {}

    /**
     * @param  array{name: string, email?: string|null, phone?: string|null, notes?: string|null}  $fields
     */
    public function handle(User $user, array $fields, ?TelegramParticipant $link = null): Customer
    {
        return DB::transaction(function () use ($user, $fields, $link): Customer {
            $customer = Customer::query()->create($fields);

            // Les détails restent vides : jamais les valeurs saisies (Q54 §7).
            $this->activity->record($user, ActivityAction::CustomerCreated, $customer);

            if ($link !== null) {
                $this->linkIdentity->handle($user, $customer, $link);
            }

            return $customer;
        });
    }
}
