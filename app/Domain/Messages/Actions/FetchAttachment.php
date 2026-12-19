<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Events\AttachmentFailed;
use App\Domain\Messages\Events\AttachmentStored;
use App\Domain\Messages\Exceptions\AttachmentFetchFailed;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Telegram\TelegramApiException;
use App\Domain\Telegram\TelegramClient;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Récupère un fichier reçu de Telegram et le range sur le disque privé
 * `attachments` (F19, R19, R29, Q40, Q47). Seul point qui change le statut
 * d'une pièce jointe `pending` : toujours par une mise à jour gardée
 * `status = pending`, pour qu'un doublon ne produise ni double fichier ni
 * double événement.
 *
 * Lance `TelegramApiException` ou `AttachmentFetchFailed` : le job décide de
 * l'attente et des tentatives. L'adresse de téléchargement (donc le token)
 * n'existe que dans `TelegramClient` ; rien ici ne la voit (INV-4).
 */
class FetchAttachment
{
    private const UNKNOWN_MIME_TYPE = 'application/octet-stream';

    public function __construct(private readonly TelegramClient $telegram) {}

    /**
     * @throws TelegramApiException
     * @throws AttachmentFetchFailed
     */
    public function handle(int $attachmentId): void
    {
        $attachment = Attachment::query()->with('message.chat.bot')->find($attachmentId);

        // Une seule récupération par pièce jointe : stockée, trop grosse ou en échec, on n'y revient pas.
        if ($attachment === null || $attachment->status !== AttachmentStatus::Pending) {
            return;
        }

        if ($attachment->telegram_file_id === null) {
            $this->finish($attachment, AttachmentStatus::Failed, 'no file reference');

            return;
        }

        $maxBytes = Attachment::maxBytes();

        // Taille annoncée par le message : aucun appel à Telegram.
        if ($attachment->size !== null && $attachment->size > $maxBytes) {
            $this->finish($attachment, AttachmentStatus::TooLarge);

            return;
        }

        $token = $attachment->message->chat->bot->token();

        try {
            $file = $this->telegram->getFile($token, $attachment->telegram_file_id);
        } catch (TelegramApiException $e) {
            if ($e->errorCode === 400 && stripos($e->description, 'file is too big') !== false) {
                $this->finish($attachment, AttachmentStatus::TooLarge);

                return;
            }

            throw $e;
        }

        $announced = $file['file_size'];

        if ($announced !== null && $announced > $maxBytes) {
            $this->finish($attachment, AttachmentStatus::TooLarge);

            return;
        }

        $disk = Storage::disk('attachments');
        $path = now('UTC')->format('Y/m').'/'.Str::uuid();

        $temp = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($temp === false) {
            throw AttachmentFetchFailed::because('temporary stream unavailable');
        }

        try {
            $limit = $announced ?? $maxBytes;
            $bytes = $this->telegram->downloadFile($token, $file['file_path'], $limit, $temp);

            if ($bytes > $limit) {
                if ($announced === null) {
                    $this->finish($attachment, AttachmentStatus::TooLarge);

                    return;
                }

                throw AttachmentFetchFailed::because('size mismatch');
            }

            if ($announced !== null && $bytes !== $announced) {
                throw AttachmentFetchFailed::because('size mismatch');
            }

            $mime = $this->sniffMimeType($temp, $bytes);

            rewind($temp);
            $this->storeFile($attachment, $disk, $path, $temp, $bytes, $mime);
        } finally {
            if (is_resource($temp)) {
                fclose($temp);
            }
        }
    }

    /**
     * Passe la pièce jointe en `failed` après la dernière tentative (appelé par
     * le job). Sans effet si elle n'est plus `pending`.
     */
    public function markFailed(int $attachmentId, string $error): void
    {
        $attachment = Attachment::query()->with('message')->find($attachmentId);

        if ($attachment !== null) {
            $this->finish($attachment, AttachmentStatus::Failed, $error);
        }
    }

    /**
     * Type lu dans le contenu du fichier reçu (jamais dans l'annonce de
     * Telegram ni dans le nom, Q47 §4) ; sans type reconnu, ou pour un fichier
     * vide, `application/octet-stream`. Le disque ne peut pas le dire : le
     * chemin n'a pas d'extension et Flysystem lève une erreur quand le contenu
     * ne donne rien.
     *
     * @param  resource  $stream
     */
    private function sniffMimeType($stream, int $bytes): string
    {
        if ($bytes === 0) {
            return self::UNKNOWN_MIME_TYPE;
        }

        try {
            rewind($stream);
            $head = (string) stream_get_contents($stream, 1_048_576);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($head);
        } catch (Throwable) {
            return self::UNKNOWN_MIME_TYPE;
        }

        return is_string($mime) && $mime !== '' ? $mime : self::UNKNOWN_MIME_TYPE;
    }

    /**
     * Écrit le fichier puis réclame `pending → stored`. Si l'écriture, la
     * réclamation ou n'importe quoi entre les deux échoue, le fichier (même
     * partiel) est effacé ; il l'est aussi quand un doublon a gagné la course
     * (Q47 §5).
     *
     * @param  resource  $stream
     */
    private function storeFile(Attachment $attachment, Filesystem $disk, string $path, $stream, int $bytes, string $mime): void
    {
        try {
            $disk->writeStream($path, $stream);

            $claimed = DB::transaction(function () use ($attachment, $path, $bytes, $mime): int {
                $claimed = Attachment::query()
                    ->whereKey($attachment->id)
                    ->where('status', AttachmentStatus::Pending)
                    ->update([
                        'storage_path' => $path,
                        'mime_type' => $mime,
                        'size' => $bytes,
                        'status' => AttachmentStatus::Stored,
                        'error_message' => null,
                        'updated_at' => now(),
                    ]);

                if ($claimed > 0) {
                    AttachmentStored::dispatch($attachment->id, $attachment->message_id, $attachment->message->conversation_id);
                }

                return $claimed;
            });
        } catch (Throwable $e) {
            $this->discard($disk, $path);

            throw $e;
        }

        if ($claimed === 0) {
            $this->discard($disk, $path);
        }
    }

    private function discard(Filesystem $disk, string $path): void
    {
        try {
            $disk->delete($path);
        } catch (Throwable) {
            // Un fichier orphelin ne doit pas masquer l'erreur d'origine.
        }
    }

    private function finish(Attachment $attachment, AttachmentStatus $status, ?string $error = null): void
    {
        $changed = Attachment::query()
            ->whereKey($attachment->id)
            ->where('status', AttachmentStatus::Pending)
            ->update([
                'status' => $status,
                'error_message' => $error === null ? null : Str::limit($error, 500),
                'updated_at' => now(),
            ]);

        if ($changed > 0) {
            AttachmentFailed::dispatch($attachment->id, $attachment->message_id, $attachment->message->conversation_id);
        }
    }
}
