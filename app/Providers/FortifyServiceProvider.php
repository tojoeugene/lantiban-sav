<?php

namespace App\Providers;

use App\Domain\Identity\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Seules la connexion et la déconnexion existent (F01) : les routes
        // sont déclarées dans routes/web.php.
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Un compte inactif est refusé avec le même message qu'un mauvais mot de
     * passe : la réponse ne révèle jamais qu'un compte existe (E01-REQ-05/06).
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()
                ->where('email', Str::lower($request->string(Fortify::username())->toString()))
                ->first();

            if ($user === null || ! $user->is_active) {
                return null;
            }

            return Hash::check($request->string('password')->toString(), $user->password) ? $user : null;
        });
    }

    private function configureViews(): void
    {
        // `?compte=desactive` : arrivée depuis la coupure d'une session désactivée (Q49 §7).
        Fortify::loginView(fn () => Inertia::render('auth/Login', [
            'status' => request()->query('compte') === 'desactive' ? 'Votre compte a été désactivé.' : null,
        ]));
    }

    /**
     * Cinq tentatives par minute pour un même couple e-mail + adresse IP ;
     * la sixième est refusée avec le texte fixe d'EXPERIENCE.md (E01-REQ-07).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->string(Fortify::username())->toString()).'|'.$request->ip());

            return Limit::perMinute(5)
                ->by($throttleKey)
                ->response(function (): never {
                    throw ValidationException::withMessages([
                        Fortify::username() => __('auth.throttle'),
                    ]);
                });
        });
    }
}
