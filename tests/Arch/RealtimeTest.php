<?php

use App\Domain\Realtime\Enums\RealtimeEvent;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Symfony\Component\Finder\Finder;

// INV-4, AD-5, Q49 : une diffusion ne porte que des identifiants. Aucune
// classe d'événement temps réel ne reçoit un modèle, qui serait sérialisé.

/**
 * @return list<class-string>
 */
function realtimeEventClasses(): array
{
    $classes = [];

    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app/Domain/Realtime/Events') as $file) {
        $classes[] = 'App\\Domain\\Realtime\\Events\\'.$file->getBasename('.php');
    }

    return $classes;
}

it('broadcasts every realtime event immediately', function () {
    expect(realtimeEventClasses())->not->toBe([]);

    foreach (realtimeEventClasses() as $class) {
        expect(is_subclass_of($class, ShouldBroadcastNow::class))->toBeTrue($class);
    }
});

it('types the constructor of every realtime event with int, RealtimeEvent or array only', function () {
    foreach (realtimeEventClasses() as $class) {
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();

            expect($type)->toBeInstanceOf(ReflectionNamedType::class)
                ->and(in_array($type->getName(), ['int', 'array', RealtimeEvent::class], true))->toBeTrue("{$class}::\${$parameter->getName()}");
        }
    }
});

it('uses no model trait in a realtime event', function () {
    foreach (realtimeEventClasses() as $class) {
        expect(class_uses($class))->not->toContain('Illuminate\\Queue\\SerializesModels');
    }
});

it('builds channel names only in Channels', function () {
    $offenders = [];
    $root = dirname(__DIR__, 2);

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        if ($path === 'app/Domain/Realtime/Channels.php') {
            continue;
        }

        if (preg_match('/[\'"](user|conversation|team)\.(\{|\$)|[\'"]conversations\.unrouted/', (string) file_get_contents($file->getPathname())) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
