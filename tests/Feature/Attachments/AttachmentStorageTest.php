<?php

// E03-REQ-47 : les fichiers reçus vivent sur un disque privé, jamais servi
// directement ni lié au dossier public ; deux routes seulement les sortent.

it('keeps the attachment disk private and unserved', function () {
    $disk = config('filesystems.disks.attachments');

    expect(str_starts_with((string) $disk['root'], public_path()))->toBeFalse()
        ->and($disk['serve'])->toBeFalse()
        ->and($disk['visibility'])->toBe('private')
        ->and(config('filesystems.links'))->toBe([public_path('storage') => storage_path('app/public')]);
});

it('exposes exactly two authenticated GET routes for the files, without a can: middleware', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'pieces-jointes'));

    expect($routes->map(fn ($route): string => (string) $route->getName())->sort()->values()->all())->toBe(['attachments.download', 'attachments.preview'])
        ->and($routes->every(fn ($route): bool => $route->methods() === ['GET', 'HEAD']))->toBeTrue()
        ->and($routes->every(fn ($route): bool => in_array('auth', $route->gatherMiddleware(), true)))->toBeTrue()
        ->and($routes->every(fn ($route): bool => collect($route->gatherMiddleware())->filter(fn ($m): bool => is_string($m) && str_starts_with($m, 'can:'))->isEmpty()))->toBeTrue();
});
