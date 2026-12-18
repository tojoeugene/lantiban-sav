<?php

namespace App\Domain\Teams\Actions;

use App\Domain\Teams\Models\Team;
use Illuminate\Support\Facades\DB;

class UpdateTeam
{
    public function handle(Team $team, string $name, ?string $description): Team
    {
        return DB::transaction(function () use ($team, $name, $description): Team {
            $team->update(['name' => $name, 'description' => $description]);

            return $team;
        });
    }
}
