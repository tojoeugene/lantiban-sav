<?php

use App\Domain\Messages\Events\AttachmentFailed;
use App\Domain\Messages\Events\AttachmentStored;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Symfony\Component\Finder\Finder;

// INV-4 (Q47) : l'adresse de la Bot API, donc du téléchargement, porte le
// token ; elle n'existe que dans le client. Les fichiers reçus ne sortent que
// par les deux routes de pièces jointes.

it('writes the Telegram address only in TelegramClient', function () {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        if (str_contains((string) file_get_contents($file->getPathname()), 'api.telegram.org')) {
            $offenders[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }

    expect($offenders)->toBe(['app/Domain/Telegram/TelegramClient.php']);
});

it('queues the fetch after commit on the default queue', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/app/Jobs/Telegram/FetchTelegramAttachment.php');

    expect(is_subclass_of(FetchTelegramAttachment::class, ShouldQueueAfterCommit::class))->toBeTrue()
        ->and($source)->toContain("onQueue('default')");
});

it('dispatches the attachment events after commit', function (string $event) {
    expect(is_subclass_of($event, ShouldDispatchAfterCommit::class))->toBeTrue();
})->with([AttachmentStored::class, AttachmentFailed::class]);

// INV-4, Q48 §3 : le type d'un fichier envoyé vient de son contenu (`finfo`),
// jamais du type annoncé par le navigateur ni de l'extension du nom.
it('never trusts the client type or extension of an upload', function () {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        $source = (string) file_get_contents($file->getPathname());

        foreach (['getClientMimeType', 'getClientOriginalExtension', 'guessExtension'] as $call) {
            if (str_contains($source, $call)) {
                $offenders[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)).' '.$call;
            }
        }
    }

    expect($offenders)->toBe([]);
});
