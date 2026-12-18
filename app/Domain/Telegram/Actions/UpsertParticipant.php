<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Exceptions\MalformedUpdate;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

/**
 * Retrouve ou crée un participant par son identifiant numérique Telegram, et
 * rafraîchit son nom et son `username` à chaque message (R08).
 */
class UpsertParticipant
{
    /**
     * @param  array<string, mixed>  $user  objet `from` de Telegram
     */
    public function handle(array $user): TelegramParticipant
    {
        $id = $user['id'] ?? null;

        if (! is_int($id)) {
            throw new MalformedUpdate('from.id missing');
        }

        TelegramParticipant::query()->upsert([[
            'telegram_user_id' => $id,
            'username' => $this->text($user['username'] ?? null),
            'first_name' => $this->text($user['first_name'] ?? null),
            'last_name' => $this->text($user['last_name'] ?? null),
            'language_code' => $this->text($user['language_code'] ?? null),
            'is_bot' => (bool) ($user['is_bot'] ?? false),
            'updated_from_telegram_at' => now(),
        ]], ['telegram_user_id'], [
            'username',
            'first_name',
            'last_name',
            // Telegram ne fournit pas toujours la langue (Q39 §7) : l'absence ne l'efface pas.
            'language_code' => DB::raw('COALESCE(excluded.language_code, telegram_participants.language_code)'),
            'is_bot',
            'updated_from_telegram_at',
        ]);

        return TelegramParticipant::query()->where('telegram_user_id', $id)->firstOrFail();
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
