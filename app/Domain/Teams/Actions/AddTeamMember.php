<?php

namespace App\Domain\Teams\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use Illuminate\Support\Facades\DB;

class AddTeamMember
{
    public function handle(Team $team, User $user): void
    {
        DB::transaction(function () use ($team, $user): void {
            $team->members()->syncWithoutDetaching([$user->getKey()]);
        });
    }
}
