<?php

namespace App\Console\Commands;

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Models\Attachment;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Illuminate\Console\Command;

/**
 * Remet en file la récupération des fichiers restés `pending` (Q47 §1) :
 * reçus avant le Lot 3, ou dont la mise en file a échoué. À lancer une fois au
 * déploiement du Lot 3. Sans risque à relancer : le job ignore une pièce
 * jointe qui n'est plus `pending`.
 */
class FetchPendingAttachmentsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sav:fetch-pending-attachments';

    /**
     * @var string
     */
    protected $description = 'Remet en file la récupération des pièces jointes en attente';

    public function handle(): int
    {
        $count = 0;

        Attachment::query()
            ->where('status', AttachmentStatus::Pending)
            ->whereNotNull('telegram_file_id')
            ->chunkById(100, function ($attachments) use (&$count): void {
                foreach ($attachments as $attachment) {
                    FetchTelegramAttachment::dispatch($attachment->id);
                    $count++;
                }
            });

        $this->info("{$count} pièce(s) jointe(s) en attente mise(s) en file.");

        return self::SUCCESS;
    }
}
