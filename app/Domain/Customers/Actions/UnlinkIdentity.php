<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

/**
 * Retire le lien entre une fiche et une identité (Q50 §3). La fiche, le
 * participant et ses messages restent. Un lien déjà retiré est « introuvable »
 * (Q54 §8).
 */
class UnlinkIdentity
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $user, Customer $customer, TelegramParticipant $participant): void
    {
        DB::transaction(function () use ($user, $customer, $participant): void {
            $deleted = DB::table('customer_identities')
                ->where('customer_id', $customer->id)
                ->where('telegram_participant_id', $participant->id)
                ->delete();

            abort_if($deleted === 0, 404);

            $this->activity->record($user, ActivityAction::CustomerIdentityUnlinked, $customer, ['participant_id' => $participant->id]);
        });
    }
}
