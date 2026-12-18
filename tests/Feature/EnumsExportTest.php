<?php

use App\Console\Commands\ExportEnumsCommand;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;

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

it('exports the inbound enums with their French labels', function () {
    $generated = (new ExportEnumsCommand)->render();

    $expected = [
        UpdateStatus::class => ['Reçu', 'Traité', 'En échec', 'Ignoré'],
        ChatType::class => ['Privé', 'Groupe', 'Supergroupe', 'Canal'],
        ConversationStatus::class => ['Ouverte', 'Fermée'],
        ConversationPriority::class => ['Basse', 'Normale', 'Haute', 'Urgente'],
        MessageDirection::class => ['Entrant', 'Sortant', 'Note interne'],
    ];

    foreach ($expected as $enum => $labels) {
        expect($enum::cases())->toHaveCount(count($labels))
            ->and(array_map(fn ($case) => $case->label(), $enum::cases()))->toBe($labels)
            ->and(in_array($enum, ExportEnumsCommand::ENUMS, true))->toBeTrue();

        foreach ($enum::cases() as $case) {
            expect($generated)->toContain("'{$case->value}': '{$case->label()}'");
        }
    }
    expect($generated)->toContain('export const MessageDirection', 'export const ConversationPriority');
});

it('exports ChatMemberStatus with its six French labels', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(array_map(fn ($case) => $case->label(), ChatMemberStatus::cases()))
        ->toBe(['Propriétaire', 'Administrateur', 'Membre', 'Restreint', 'Parti', 'Exclu'])
        ->and(in_array(ChatMemberStatus::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and($generated)->toContain('export const ChatMemberStatus');

    foreach (ChatMemberStatus::cases() as $case) {
        expect($generated)->toContain("'{$case->value}': '{$case->label()}'");
    }
});
