<?php

namespace App\Console\Commands;

use App\Domain\Conversations\Enums\ConversationKind;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Realtime\Enums\RealtimeEvent;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use BackedEnum;
use Illuminate\Console\Command;
use ReflectionEnum;

/**
 * AD-11 : les enums PHP sont écrites une seule fois ; le frontend lit le
 * fichier généré (valeurs, types et libellés) au lieu de recopier des chaînes.
 */
class ExportEnumsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'enums:export';

    /**
     * @var string
     */
    protected $description = 'Écrit les enums exposées au frontend dans resources/js/types/enums.generated.ts';

    /**
     * Enums exposées au frontend. Une enum de plus s'ajoute à cette liste.
     *
     * @var list<class-string<BackedEnum>>
     */
    public const ENUMS = [
        Permission::class,
        RoleName::class,
        BotStatus::class,
        UpdateStatus::class,
        ChatType::class,
        ChatMemberStatus::class,
        ConversationKind::class,
        ConversationStatus::class,
        ConversationPriority::class,
        MessageDirection::class,
        MessageType::class,
        AttachmentStatus::class,
        SendStatus::class,
        RealtimeEvent::class,
        TicketStatus::class,
        TicketPriority::class,
        TicketListView::class,
    ];

    public static function path(): string
    {
        return resource_path('js/types/enums.generated.ts');
    }

    public function handle(): int
    {
        file_put_contents(self::path(), $this->render());

        $this->info('resources/js/types/enums.generated.ts écrit.');

        return self::SUCCESS;
    }

    public function render(): string
    {
        $out = "// Fichier généré par `php artisan enums:export` (AD-11) : ne pas modifier à la main.\n";

        foreach (self::ENUMS as $enum) {
            $name = (new ReflectionEnum($enum))->getShortName();
            $cases = $enum::cases();

            $out .= "\nexport const {$name} = {\n";
            foreach ($cases as $case) {
                $out .= "    {$case->name}: '{$case->value}',\n";
            }
            $out .= "} as const;\n\n";
            $out .= "export type {$name} = (typeof {$name})[keyof typeof {$name}];\n";

            if (method_exists($enum, 'label')) {
                $out .= "\nexport const {$name}Labels: Record<{$name}, string> = {\n";
                foreach ($cases as $case) {
                    $label = str_replace(['\\', "'"], ['\\\\', "\\'"], $case->label()); // @phpstan-ignore method.notFound
                    $out .= "    '{$case->value}': '{$label}',\n";
                }
                $out .= "};\n";
            }
        }

        return $out;
    }
}
