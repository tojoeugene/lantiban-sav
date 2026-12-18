<?php

use App\Console\Commands\ExportEnumsCommand;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Telegram\Enums\BotStatus;

it('keeps the committed TypeScript enums in sync with the PHP enums', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(file_get_contents(ExportEnumsCommand::path()))->toBe(
        $generated,
        'resources/js/types/enums.generated.ts est périmé : lancez `php artisan enums:export`.',
    );
});

it('exports every case, with the French labels of RoleName', function () {
    $generated = (new ExportEnumsCommand)->render();

    foreach (Permission::cases() as $permission) {
        expect($generated)->toContain("'{$permission->value}'");
    }
    foreach (RoleName::cases() as $role) {
        expect($generated)->toContain("'{$role->value}': '{$role->label()}'");
    }
});

it('exports the four bot statuses with their French labels', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(BotStatus::cases())->toHaveCount(4);
    foreach (BotStatus::cases() as $status) {
        expect($generated)->toContain("'{$status->value}': '{$status->label()}'");
    }
    expect($generated)->toContain('Connecté · webhook actif', 'Webhook non joignable depuis Telegram', 'Token refusé par Telegram', 'Webhook non configuré');
});

it('writes the file with the artisan command', function () {
    $path = ExportEnumsCommand::path();
    $before = file_get_contents($path);

    try {
        $this->artisan('enums:export')->assertSuccessful();

        expect(file_get_contents($path))->toBe($before);
    } finally {
        // Laisse le fichier suivi exactement comme trouvé.
        file_put_contents($path, $before);
    }
});
