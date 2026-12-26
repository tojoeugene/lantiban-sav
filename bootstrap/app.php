<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            // Webhooks Telegram : hors du groupe `web` (ni session, ni CSRF).
            Route::middleware([])->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            EnsureUserIsActive::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Le token d'un bot ne doit jamais revenir dans l'ancienne saisie de la session (INV-4).
        $exceptions->dontFlash(['token']);

        // Le message d'une erreur SQL cite la requête et ses valeurs, donc le
        // texte des messages (INV-4) : le journal ne garde que la classe, le
        // SQLSTATE et l'endroit, et le rapport par défaut est arrêté.
        // `PDOException` couvre `QueryException` et les interblocages.
        $exceptions->report(function (PDOException $e): bool {
            $vendor = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;
            $place = ['file' => $e->getFile(), 'line' => $e->getLine()];

            // Le premier appel hors des dépendances : la ligne de l'application.
            foreach ($e->getTrace() as $frame) {
                if (isset($frame['file'], $frame['line']) && ! str_contains($frame['file'], $vendor)) {
                    $place = ['file' => $frame['file'], 'line' => $frame['line']];

                    break;
                }
            }

            Log::error('Database error', [
                'exception' => $e::class,
                'sqlstate' => (string) ($e->errorInfo[0] ?? $e->getCode()),
                ...$place,
            ]);

            return false;
        });

        // Le webhook répond toujours en JSON : la page d'erreur HTML du mode debug
        // afficherait les en-têtes (secret) et le corps de l'update (INV-4).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );

        // Accès refusé (R17, F10) : une requête Inertia d'un utilisateur connecté
        // reçoit la page « Vous n'avez pas accès à cette page. » dans la coque de
        // l'application ; les autres requêtes gardent la vue Blade d'erreur.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if ($response->getStatusCode() === 403 && $request->header('X-Inertia') !== null && $request->user() !== null) {
                return Inertia::render('errors/Forbidden')->toResponse($request)->setStatusCode(403);
            }

            return $response;
        });
    })->create();
