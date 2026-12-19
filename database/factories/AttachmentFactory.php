<?php

namespace Database\Factories;

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pièce jointe de test, en attente de récupération (aucun fichier réel).
 *
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory(),
            'telegram_file_id' => 'TEST-FILE-'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'storage_path' => null,
            'original_name' => 'fichier.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 2048,
            'status' => AttachmentStatus::Pending,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => AttachmentStatus::Pending]);
    }

    /**
     * Fichier récupéré : le test dépose ses octets sur le disque `attachments`
     * (ou son faux) au même chemin.
     */
    public function stored(string $path): static
    {
        return $this->state(fn (): array => ['status' => AttachmentStatus::Stored, 'storage_path' => $path]);
    }

    public function tooLarge(): static
    {
        return $this->state(fn (): array => ['status' => AttachmentStatus::TooLarge, 'storage_path' => null]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => AttachmentStatus::Failed,
            'storage_path' => null,
            'error_message' => 'Telegram getFile failed (500): Internal Server Error',
        ]);
    }
}
