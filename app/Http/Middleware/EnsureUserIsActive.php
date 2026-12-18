<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coupe la session d'un compte désactivé qui l'a encore ouverte (R30,
 * E01-REQ-19). La désactivation supprime déjà les lignes de `sessions` ;
 * ce filet couvre les autres pilotes de session et les requêtes en vol.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::guard()->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Inertia::flash('status', 'Votre compte a été désactivé.');

            return redirect()->route('login');
        }

        return $next($request);
    }
}
