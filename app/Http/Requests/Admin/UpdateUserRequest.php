<?php

namespace App\Http\Requests\Admin;

use App\Domain\Identity\Models\User;

class UpdateUserRequest extends UserRequest
{
    protected function editedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
