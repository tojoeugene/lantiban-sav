<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

class ReactivateUser
{
    public function handle(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $user->forceFill(['is_active' => true])->save();

            return $user;
        });
    }
}
