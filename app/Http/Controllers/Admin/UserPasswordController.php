<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\GeneratePassword;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class UserPasswordController extends Controller
{
    public function store(User $user, GeneratePassword $generatePassword): RedirectResponse
    {
        $password = $generatePassword->handle($user);

        Inertia::flash('generatedPassword', ['userName' => $user->name, 'password' => $password]);

        return to_route('admin.users.index');
    }
}
