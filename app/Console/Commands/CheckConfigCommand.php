<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Contrôle la configuration de production avant le démarrage d'un conteneur PHP
 * (docs/05 §9) : un réglage obligatoire vide ou un mode dangereux donne un code
 * de sortie non nul. Lit `config()` seulement, n'ouvre pas la base et
 * n'affiche jamais une valeur (INV-4) : seuls les noms des variables sortent.
 */
class CheckConfigCommand extends Command
{
    /**
     * Réglages obligatoires : variable d'environnement => clé de configuration.
     *
     * @var array<string, string>
     */
    public const REQUIRED = [
        'APP_KEY' => 'app.key',
        'APP_URL' => 'app.url',
        'DB_HOST' => 'database.connections.pgsql.host',
        'DB_DATABASE' => 'database.connections.pgsql.database',
        'DB_USERNAME' => 'database.connections.pgsql.username',
        'DB_PASSWORD' => 'database.connections.pgsql.password',
        'REDIS_HOST' => 'database.redis.default.host',
        'REVERB_APP_ID' => 'reverb.apps.apps.0.app_id',
        'REVERB_APP_KEY' => 'reverb.apps.apps.0.key',
        'REVERB_APP_SECRET' => 'reverb.apps.apps.0.secret',
        'REVERB_HOST' => 'reverb.apps.apps.0.options.host',
    ];

    /**
     * @var string
     */
    protected $signature = 'sav:check-config';

    /**
     * @var string
     */
    protected $description = 'Vérifie la configuration de production avant le démarrage';

    public function handle(): int
    {
        $errors = [...$this->emptySettings(), ...$this->dangerousSettings()];

        if ($errors === []) {
            return self::SUCCESS;
        }

        $this->line('Configuration refusée, le démarrage est arrêté :');

        foreach ($errors as $error) {
            $this->line('- '.$error);
        }

        return self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function emptySettings(): array
    {
        $errors = [];

        foreach (self::REQUIRED as $variable => $key) {
            if (blank(config($key))) {
                $errors[] = "{$variable} est vide.";
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function dangerousSettings(): array
    {
        $errors = [];

        if (config('app.env') !== 'production') {
            $errors[] = 'APP_ENV doit valoir « production ».';
        }

        if (config('app.debug')) {
            $errors[] = 'APP_DEBUG doit valoir « false ».';
        }

        // Une adresse vide est déjà signalée ci-dessus.
        $url = (string) config('app.url');

        if ($url !== '' && (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' || blank(parse_url($url, PHP_URL_HOST)))) {
            $errors[] = 'APP_URL doit être une adresse en https://.';
        }

        if (! filter_var(config('session.secure'), FILTER_VALIDATE_BOOLEAN)) {
            $errors[] = 'SESSION_SECURE_COOKIE doit valoir « true ».';
        }

        if (! filter_var(config('session.encrypt'), FILTER_VALIDATE_BOOLEAN)) {
            $errors[] = 'SESSION_ENCRYPT doit valoir « true ».';
        }

        return $errors;
    }
}
