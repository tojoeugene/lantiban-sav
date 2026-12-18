<?php

use Symfony\Component\Finder\Finder;

// env() ne se lit que dans config/*.php (socle d'architecture,
// « Configuration »). Le test d'architecture ne voit que les classes
// chargées par Composer : ce test couvre les autres fichiers PHP.
it('does not call env() in routes, bootstrap, database or views', function () {
    $root = dirname(__DIR__, 2);

    $files = Finder::create()
        ->files()
        ->name('*.php')
        ->in([
            $root.'/routes',
            $root.'/bootstrap',
            $root.'/database',
            $root.'/resources/views',
        ])
        ->exclude('cache');

    $offenders = [];

    foreach ($files as $file) {
        if (preg_match('/(?<![\w$>:])env\s*\(/', $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
