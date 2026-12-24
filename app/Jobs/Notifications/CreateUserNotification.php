<?php

namespace App\Jobs\Notifications;

use App\Domain\Notifications\Actions\CreateNotification;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Exceptions\NotificationCreationFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notification d'un destinataire (F15, Q62, Q72), dans la file `default`. La
 * charge ne porte que des identifiants et des valeurs d'enum (INV-4) ;
 * `eventId` est conservé par les relances, la base refuse donc un doublon.
 */
class CreateUserNotification implements ShouldQueue, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * Attentes avant la 2e et la 3e tentative (Q72 §4).
     *
     * @var list<int>
     */
    public array $backoff = [5, 30];

    public int $timeout = 30;

    /**
     * @param  array<string, int|string>  $data
     */
    public function __construct(
        public readonly string $eventId,
        public readonly int $userId,
        public readonly NotificationType $type,
        public readonly array $data,
    ) {
        $this->onQueue('default');
    }

    public function handle(CreateNotification $create): void
    {
        try {
            $create->handle($this->eventId, $this->userId, $this->type, $this->data);
        } catch (Throwable $e) {
            // Ni message ni précédente : rien de l'erreur d'origine n'atteint le
            // journal ni `failed_jobs` (Q72 §4).
            throw NotificationCreationFailed::from($e);
        }
    }

    public function failed(Throwable $e): void
    {
        // Jamais le message de l'exception (Q72 §4) : type et identifiants seulement.
        Log::warning('Notification creation failed', [
            'type' => $this->type->value,
            'event_id' => $this->eventId,
            'user_id' => $this->userId,
            $this->type->elementKey() => $this->data[$this->type->elementKey()] ?? null,
        ]);
    }
}
