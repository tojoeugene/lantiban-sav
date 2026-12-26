<?php

namespace App\Console\Commands;

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\FetchTelegramAttachment;
use App\Jobs\Telegram\ProcessUpdate;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Remet en file ce qui attend depuis plus de 10 minutes (Q82), lancée toutes les
 * 5 minutes par le scheduler : updates `received`, chats qui ont une réponse
 * `pending`, pièces jointes `pending`. Elle ne fait que relancer les jobs
 * existants : ni appel à Telegram, ni changement de statut. Pour un update ou
 * une réponse, un job encore en file, en attente ou en cours rend le doublon
 * sans effet (verrous et statuts). Pas pour une pièce jointe : une attente 429
 * n'est qu'un `release` et le verrou d'unicité dure 600 s ; si le job d'origine
 * attend encore après 10 minutes, le second appelle Telegram aussitôt (l'état
 * final reste unique).
 */
class RequeueLostWorkCommand extends Command
{
    /** Âge, en minutes, à partir duquel un travail est tenu pour perdu. */
    private const AGE_MINUTES = 10;

    /**
     * @var string
     */
    protected $signature = 'sav:requeue-lost-work';

    /**
     * @var string
     */
    protected $description = 'Remet en file le travail en attente depuis plus de 10 minutes';

    public function handle(): int
    {
        $counts = [
            'updates' => $this->requeueUpdates(),
            'reply_chats' => $this->requeueReplies(),
            'attachments' => $this->requeueAttachments(),
        ];

        if (array_sum($counts) > 0) {
            // Des nombres seulement (INV-4).
            Log::info('Waiting work found, relaunched if not already queued', $counts);
        }

        // Ce qui a été trouvé : un verrou d'unicité peut écarter la mise en file.
        $this->info("Travail en attente trouvé : {$counts['updates']} update(s), {$counts['reply_chats']} chat(s) avec des réponses, {$counts['attachments']} pièce(s) jointe(s) ; relancé s'il n'est pas déjà en file.");

        return self::SUCCESS;
    }

    private function requeueUpdates(): int
    {
        // Les plus anciens d'abord, comme à la réception.
        $ids = TelegramUpdate::query()
            ->where('status', UpdateStatus::Received)
            ->where('received_at', '<', now()->subMinutes(self::AGE_MINUTES))
            ->orderBy('received_at')
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            ProcessUpdate::dispatch($id);
        }

        return $ids->count();
    }

    /**
     * Un job par chat, jamais par réponse : l'ordre reste celui du job. L'âge se
     * lit sur `updated_at`, que la réservation, l'attente et « Réessayer »
     * déplacent. Un simple `dispatch()`, pas la mise en file de la réception, qui
     * met la réponse en échec quand Redis est indisponible : ici rien ne doit
     * changer.
     */
    private function requeueReplies(): int
    {
        // INV-2 : seules les réponses sortantes, jamais une note interne.
        $chatIds = Message::query()
            ->where('direction', MessageDirection::Outgoing)
            ->where('send_status', SendStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(self::AGE_MINUTES))
            ->distinct()
            ->orderBy('telegram_chat_id')
            ->pluck('telegram_chat_id');

        foreach ($chatIds as $chatId) {
            SendPendingMessages::dispatch($chatId);
        }

        return $chatIds->count();
    }

    private function requeueAttachments(): int
    {
        $ids = Attachment::query()
            ->where('status', AttachmentStatus::Pending)
            ->whereNotNull('telegram_file_id')
            ->where('created_at', '<', now()->subMinutes(self::AGE_MINUTES))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            FetchTelegramAttachment::dispatch($id);
        }

        return $ids->count();
    }
}
