<?php

use App\Console\Commands\ExportEnumsCommand;
use App\Domain\Conversations\Enums\ConversationKind;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;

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

it('exports MessageType and AttachmentStatus with their French labels', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(MessageType::cases())->toHaveCount(15)
        ->and(array_map(fn ($case) => $case->label(), MessageType::cases()))->toBe([
            'Texte', 'Photo', 'Document', 'Vidéo', 'Audio', 'Message vocal', 'Message vidéo', 'GIF',
            'Autocollant', 'Position', 'Lieu', 'Contact', 'Sondage', 'Dé', 'Non pris en charge',
        ])
        ->and(AttachmentStatus::cases())->toHaveCount(5)
        ->and(array_map(fn ($case) => $case->label(), AttachmentStatus::cases()))
        ->toBe(['En attente', 'Enregistré', 'Trop volumineux', 'Non pris en charge', 'Échec'])
        ->and(in_array(MessageType::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and(in_array(AttachmentStatus::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and($generated)->toContain('export const MessageType', 'export const AttachmentStatus');

    foreach ([...MessageType::cases(), ...AttachmentStatus::cases()] as $case) {
        expect($generated)->toContain("'{$case->value}': '{$case->label()}'");
    }
});

it('marks exactly the file types as carrying a file', function () {
    expect(array_values(array_map(fn (MessageType $type) => $type->value, array_filter(MessageType::cases(), fn (MessageType $type) => $type->hasFile()))))
        ->toBe(['photo', 'document', 'video', 'audio', 'voice', 'video_note', 'animation', 'sticker']);
});

it('exports ConversationKind with its French labels and maps chat types', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(array_map(fn ($case) => $case->label(), ConversationKind::cases()))->toBe(['Privé', 'Groupe'])
        ->and(in_array(ConversationKind::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and($generated)->toContain('export const ConversationKind', "'private': 'Privé'", "'group': 'Groupe'")
        ->and(ConversationKind::fromChatType(ChatType::Private))->toBe(ConversationKind::Private)
        ->and(ConversationKind::fromChatType(ChatType::Group))->toBe(ConversationKind::Group)
        ->and(ConversationKind::fromChatType(ChatType::Supergroup))->toBe(ConversationKind::Group)
        ->and(ConversationKind::Private->chatTypes())->toBe([ChatType::Private])
        ->and(ConversationKind::Group->chatTypes())->toBe([ChatType::Group, ChatType::Supergroup]);
});

it('exports SendStatus with its three French labels and not SendFailure', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(array_map(fn ($case) => $case->label(), SendStatus::cases()))
        ->toBe(['Envoi en cours…', 'Envoyé', "Échec de l'envoi"])
        ->and(in_array(SendStatus::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and(in_array(SendFailure::class, ExportEnumsCommand::ENUMS, true))->toBeFalse()
        ->and($generated)->toContain(
            'export const SendStatus',
            "'pending': 'Envoi en cours…'",
            "'sent': 'Envoyé'",
            "'failed': 'Échec de l\\'envoi'",
        );
});

it('exports the ticket status and priority with their French labels', function () {
    $generated = (new ExportEnumsCommand)->render();

    expect(array_map(fn ($case) => $case->label(), TicketStatus::cases()))
        ->toBe(['Nouveau', 'Ouvert', 'En attente', 'Résolu', 'Fermé'])
        ->and(array_map(fn ($case) => $case->label(), TicketPriority::cases()))->toBe(['Basse', 'Normale', 'Haute', 'Urgente'])
        ->and(in_array(TicketStatus::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and(in_array(TicketPriority::class, ExportEnumsCommand::ENUMS, true))->toBeTrue()
        ->and($generated)->toContain('export const TicketStatus', 'export const TicketPriority');

    foreach ([...TicketStatus::cases(), ...TicketPriority::cases()] as $case) {
        expect($generated)->toContain("'{$case->value}': '{$case->label()}'");
    }
});
