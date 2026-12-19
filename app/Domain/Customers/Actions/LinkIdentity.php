<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lie une identité Telegram existante à une fiche (F12, Q50 §4, Q54 §8). Aucun
 * participant n'est créé. L'insertion ignore un doublon au lieu de lever une
 * erreur SQL : la transaction PostgreSQL n'est jamais abandonnée, et deux
 * liaisons simultanées n'enregistrent qu'un lien.
 */
class LinkIdentity
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $user, Customer $customer, TelegramParticipant $participant): void
    {
        DB::transaction(function () use ($user, $customer, $participant): void {
            $inserted = DB::table('customer_identities')->insertOrIgnore([
                'customer_id' => $customer->id,
                'telegram_participant_id' => $participant->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                throw ValidationException::withMessages(['participant_id' => 'Cette identité est déjà liée à ce client.']);
            }

            $this->activity->record($user, ActivityAction::CustomerIdentityLinked, $customer, ['participant_id' => $participant->id]);
        });
    }
}
