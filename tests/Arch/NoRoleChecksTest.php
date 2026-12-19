<?php

use App\Domain\Identity\Enums\RoleName;
use Symfony\Component\Finder\Finder;

// INV-1, AD-3, E01-REQ-13 : un droit se contrôle par permission. Les noms de
// rôle ne vivent que dans RoleName ; seule RolePermissions les relie aux droits.

/**
 * @return list<string>
 */
function appPhpFiles(string $subPath = ''): array
{
    $dir = dirname(__DIR__, 2).'/app'.($subPath === '' ? '' : '/'.$subPath);

    if (! is_dir($dir)) {
        return [];
    }

    $files = [];
    foreach (Finder::create()->files()->name('*.php')->in($dir) as $file) {
        $files[] = $file->getPathname();
    }

    return $files;
}

it('has no role-name literal in app/ outside RoleName', function () {
    $offenders = [];

    foreach (appPhpFiles() as $path) {
        if (str_ends_with(str_replace('\\', '/', $path), 'Domain/Identity/Enums/RoleName.php')) {
            continue;
        }

        foreach (RoleName::cases() as $role) {
            if (preg_match('/([\'"])'.preg_quote($role->value, '/').'\1/', (string) file_get_contents($path)) === 1) {
                $offenders[] = basename($path).' : \''.$role->value.'\'';
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('has no role-name literal in routes/channels.php', function () {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/routes/channels.php');
    $offenders = [];

    foreach (RoleName::cases() as $role) {
        if (preg_match('/([\'"])'.preg_quote($role->value, '/').'\1/', $routes) === 1) {
            $offenders[] = $role->value;
        }
    }

    expect($offenders)->toBe([]);
});

it('compares no RoleName case in policies, middleware or controllers', function () {
    $cases = implode('|', array_map(fn (RoleName $role) => $role->name, RoleName::cases()));
    $offenders = [];

    foreach ([...appPhpFiles('Policies'), ...appPhpFiles('Http'), ...appPhpFiles('Providers')] as $path) {
        if (preg_match('/RoleName::('.$cases.')\b/', (string) file_get_contents($path)) === 1) {
            $offenders[] = basename($path);
        }
    }

    expect($offenders)->toBe([]);
});

it('does not compare the role of a user in policies, middleware or controllers', function () {
    $offenders = [];

    foreach ([...appPhpFiles('Policies'), ...appPhpFiles('Http')] as $path) {
        if (preg_match('/role\??->name\s*[!=]==?|[!=]==?\s*\$[\w>?-]*role\??->name|in_array\([^;]*role\??->name|match\s*\([^)]*role|->role_id\s*[!=]==?/', (string) file_get_contents($path)) === 1) {
            $offenders[] = basename($path);
        }
    }

    expect($offenders)->toBe([]);
});
