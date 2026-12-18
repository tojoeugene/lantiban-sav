<?php

namespace App\Domain\Teams\Actions;

use App\Domain\Teams\Models\Team;
use Illuminate\Support\Facades\DB;

class CreateTeam
{
    public function handle(string $name, ?string $description): Team
    {
        return DB::transaction(fn (): Team => Team::query()->create([
            'name' => $name,
            'description' => $description,
        ]));
    }
}
