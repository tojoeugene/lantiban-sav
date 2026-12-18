<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GeneratePassword
{
    /**
     * Génère un mot de passe de 16 caractères, n'enregistre que son
     * empreinte et le renvoie une seule fois (INV-4, Q05). L'appelant ne
     * l'écrit nulle part ailleurs que dans le flash chiffré de la session.
     */
    public function handle(User $user): string
    {
        // Str::password() peut ne donner ni majuscule ni minuscule : on
        // retire jusqu'à obtenir les deux (règle de production, Q31).
        do {
            $password = Str::password(16);
        } while (preg_match('/\p{Lu}/u', $password) !== 1 || preg_match('/\p{Ll}/u', $password) !== 1);

        DB::transaction(function () use ($user, $password): void {
            $user->forceFill(['password' => $password])->save();
        });

        return $password;
    }
}
