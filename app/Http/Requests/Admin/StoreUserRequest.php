<?php

namespace App\Http\Requests\Admin;

use App\Domain\Identity\Models\User;

class StoreUserRequest extends UserRequest
{
    protected function editedUser(): ?User
    {
        return null;
    }
}
