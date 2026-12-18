<?php

namespace App\Console\Commands;

use App\Domain\Identity\Actions\CreateAdministrator;
use App\Domain\Identity\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Crée le premier administrateur (E01-REQ-04). Aucun compte par défaut
 * n'existe (INV-4) ; le mot de passe n'est jamais affiché ni journalisé.
 */
class CreateAdminCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sav:create-admin';

    /**
     * @var string
     */
    protected $description = 'Créer un compte administrateur actif';

    public function handle(CreateAdministrator $createAdministrator): int
    {
        $input = [
            'name' => trim((string) $this->ask('Nom')),
            'email' => Str::lower(trim((string) $this->ask('Adresse e-mail'))),
            'password' => (string) $this->secret('Mot de passe'),
            'password_confirmation' => (string) $this->secret('Confirmez le mot de passe'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            $this->line('Aucun compte n\'a été créé.');

            return self::FAILURE;
        }

        $user = $createAdministrator->handle($input['name'], $input['email'], $input['password']);

        $this->info('Administrateur créé : '.$user->email);

        return self::SUCCESS;
    }
}
