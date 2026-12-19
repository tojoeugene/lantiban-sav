<?php

use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\OutgoingFile;
use Illuminate\Http\UploadedFile;

/*
 * Type d'un fichier envoyé (Q48 §3, §4) : lu dans le contenu, jamais dans le
 * nom ni dans le type annoncé ; photo ou document selon les règles de Telegram.
 */

it('reads the type from the content and picks how to send it', function (string $fixture, string $as, ?string $mime, ?MessageType $type) {
    $file = OutgoingFile::inspect(uploadedFixture($fixture, $as));

    if ($mime === null) {
        expect($file)->toBeNull();

        return;
    }

    expect($file)->not->toBeNull()
        ->and($file->mimeType)->toBe($mime)
        ->and($file->messageType)->toBe($type)
        ->and($file->size)->toBe(filesize(base_path("tests/Fixtures/files/{$fixture}")));
})->with([
    'pdf' => ['facture.pdf', 'facture.pdf', 'application/pdf', MessageType::Document],
    'png is a photo' => ['pixel.png', 'pixel.png', 'image/png', MessageType::Photo],
    'jpeg is a photo' => ['photo.jpg', 'photo.jpg', 'image/jpeg', MessageType::Photo],
    'gif is a document' => ['anim.gif', 'anim.gif', 'image/gif', MessageType::Document],
    'docx' => ['devis.docx', 'devis.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', MessageType::Document],
    'text' => ['notes.txt', 'notes.txt', 'text/plain', MessageType::Document],
    'png named .bin' => ['pixel.png', 'inconnu.bin', 'image/png', MessageType::Photo],
    'exe named pdf' => ['programme.exe', 'facture.pdf', null, null],
    'html named jpg' => ['page.html', 'photo.jpg', null, null],
    'svg' => ['dessin.svg', 'dessin.svg', null, null],
    'empty' => ['vide.bin', 'vide.bin', null, null],
    'zip named docx' => ['archive.zip', 'devis.docx', null, null],
]);

it('sends an image as a photo only within Telegram limits', function (int $width, int $height, int $padTo, MessageType $type) {
    $path = tempFile(str_pad(pngOfSize($width, $height), $padTo, "\0"));

    $file = OutgoingFile::inspect(new UploadedFile($path, 'image.png', 'image/png', null, true));

    expect($file?->messageType)->toBe($type);
})->with([
    'square' => [100, 100, 0, MessageType::Photo],
    'ratio 20' => [20, 400, 0, MessageType::Photo],
    'ratio over 20' => [1, 30, 0, MessageType::Document],
    'sum of sides 10 000' => [5000, 5000, 0, MessageType::Photo],
    'sum of sides over 10 000' => [5001, 5000, 0, MessageType::Document],
    '10 000 000 bytes' => [100, 100, 10_000_000, MessageType::Photo],
    'over 10 000 000 bytes' => [100, 100, 10_000_001, MessageType::Document],
]);

it('keeps only the last segment of a client name', function () {
    $file = OutgoingFile::inspect(uploadedFixture('facture.pdf', 'C:\\Users\\agent\\..\\facture.pdf'));

    expect($file?->originalName)->toBe('facture.pdf');
});

it('gives the sent name an extension that matches the sniffed type', function (string $fixture, string $as, string $expected) {
    expect(OutgoingFile::inspect(uploadedFixture($fixture, $as))?->originalName)->toBe($expected);
})->with([
    'vbs script as text' => ['notes.txt', 'facture.vbs', 'facture.txt'],
    'ps1 script as text' => ['notes.txt', 'facture.ps1', 'facture.txt'],
    'bat script as text' => ['notes.txt', 'facture.bat', 'facture.txt'],
    'js script as text' => ['notes.txt', 'facture.js', 'facture.txt'],
    'url shortcut as text' => ['notes.txt', 'facture.url', 'facture.txt'],
    'exe name on a png' => ['pixel.png', 'x.exe', 'x.png'],
    'no extension' => ['facture.pdf', 'facture', 'facture.pdf'],
    'trailing dot' => ['facture.pdf', 'facture.', 'facture.pdf'],
    'double extension' => ['facture.pdf', 'facture.pdf.exe', 'facture.pdf.pdf'],
    'matching extension' => ['facture.pdf', 'facture.pdf', 'facture.pdf'],
    'matching extension in capitals' => ['facture.pdf', 'FACTURE.PDF', 'FACTURE.PDF'],
    'another extension of the type' => ['photo.jpg', 'photo.jpeg', 'photo.jpeg'],
    'csv read as text' => ['notes.txt', 'tableau.csv', 'tableau.csv'],
    'name with spaces in the tail' => ['notes.txt', 'rapport v1.2 final', 'rapport v1.2 final.txt'],
    'only an extension' => ['facture.pdf', '.exe', 'fichier.pdf'],
]);

it('cuts a long name to 255 characters and keeps the new extension', function () {
    $name = str_repeat('é', 200).'.vbs';

    $file = OutgoingFile::inspect(uploadedFixture('notes.txt', $name));
    $long = OutgoingFile::inspect(uploadedFixture('facture.pdf', str_repeat('é', 300).'.pdf'));

    expect($file?->originalName)->toBe(str_repeat('é', 200).'.txt')
        ->and(mb_strlen((string) $long?->originalName))->toBe(255)
        ->and($long?->originalName)->toEndWith('.pdf');
});

it('lists the sendable extensions for the picker', function () {
    expect(OutgoingFile::acceptAttribute())->toStartWith('.jpg,.jpeg')->toContain('.pdf', '.docx', '.mov');
});
