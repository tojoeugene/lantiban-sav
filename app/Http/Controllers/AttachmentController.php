<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichiers reçus (F19, R19, Q47 §6) : seul chemin par lequel leurs octets
 * quittent le serveur (INV-4). Aucun middleware `can:` : l'accès est celui de
 * `Attachment::visibleTo` (permission de voir les conversations et périmètre,
 * R17). Tout refus est un 404, le même que pour une pièce jointe non stockée
 * ou un fichier absent du disque. L'intervenant n'a donc pas accès avant le Lot 4.
 *
 * Tout est servi en `application/octet-stream` et `nosniff`, sauf les images
 * de l'aperçu, servies en ligne avec leur type lu dans le contenu.
 */
class AttachmentController extends Controller
{
    /** Téléchargement : toujours en pièce jointe. */
    public function download(Request $request, string $attachment): StreamedResponse
    {
        return $this->serve($request, $attachment, inline: false);
    }

    /** Aperçu : en ligne pour les seules images de l'aperçu, téléchargement sinon. */
    public function preview(Request $request, string $attachment): StreamedResponse
    {
        return $this->serve($request, $attachment, inline: true);
    }

    private function serve(Request $request, string $id, bool $inline): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $attachment = Attachment::query()
            ->visibleTo($user)
            ->where('status', AttachmentStatus::Stored)
            ->whereNotNull('storage_path')
            ->findOrFail($id);

        $path = (string) $attachment->storage_path;
        $disk = Storage::disk('attachments');

        if (! $disk->exists($path)) {
            Log::warning('Attachment file missing', ['attachment_id' => $attachment->id]);

            abort(404);
        }

        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        if ($inline && $attachment->isPreviewable()) {
            return $disk->response($path, $attachment->downloadName(), $headers + ['Content-Type' => (string) $attachment->mime_type, 'Content-Disposition' => $attachment->contentDisposition('inline')], 'inline');
        }

        return $disk->download($path, $attachment->downloadName(), $headers + ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => $attachment->contentDisposition('attachment')]);
    }
}
