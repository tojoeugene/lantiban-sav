<?php

namespace App\Domain\Telegram\Actions;

use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;

/**
 * Tient à jour la présence d'un participant dans un chat (Q34, Q39 §3-5). Les
 * dates sont celles de Telegram (INV-5). Ne touche jamais à une conversation.
 * À appeler dans la transaction du traitement de l'update, sous le verrou du
 * chat.
 */
class RecordChatMember
{
    /**
     * Événement signalé par Telegram : arrivée, départ, exclusion, changement
     * de statut. Un événement plus ancien que la dernière date connue de la
     * ligne ne change rien.
     *
     * @param  bool  $present  le membre est dans le chat après l'événement
     * @param  bool  $onlyIfNewer  vrai pour un statut déduit d'un message de service (arrivée, départ) :
     *                             il ne remplace jamais un statut enregistré à la même date par
     *                             `my_chat_member` ou `chat_member`, plus précis (Q39 §3)
     */
    public function status(TelegramChat $chat, TelegramParticipant $participant, ChatMemberStatus $status, bool $present, CarbonImmutable $date, bool $onlyIfNewer = false): void
    {
        $member = $this->row($chat, $participant);

        if ($member === null) {
            TelegramChatMember::query()->create([
                'telegram_chat_id' => $chat->id,
                'telegram_participant_id' => $participant->id,
                'status' => $status,
                'joined_at' => $present ? $date : null,
                'left_at' => $present ? null : $date,
            ]);

            return;
        }

        $latest = collect([$member->joined_at, $member->left_at])->filter()->max();

        if ($latest !== null && ($date->lessThan($latest) || ($onlyIfNewer && $date->equalTo($latest)))) {
            return;
        }

        if ($present) {
            // `joined_at` ne change que si le membre était absent : un passage
            // entre statuts présents garde l'arrivée connue.
            $member->joined_at = $member->left_at !== null ? $date : $member->joined_at;
            $member->left_at = null;
        } else {
            $member->left_at = $date;
        }

        $member->status = $status;
        $member->save();
    }

    /**
     * L'auteur d'un message est membre du chat : ligne `member` s'il n'en a pas,
     * ou retour après un départ antérieur au message.
     */
    public function writer(TelegramChat $chat, TelegramParticipant $participant, CarbonImmutable $date): void
    {
        $member = $this->row($chat, $participant);

        if ($member === null) {
            TelegramChatMember::query()->create([
                'telegram_chat_id' => $chat->id,
                'telegram_participant_id' => $participant->id,
                'status' => ChatMemberStatus::Member,
            ]);

            return;
        }

        if ($member->left_at !== null && $date->greaterThan($member->left_at)) {
            $member->status = ChatMemberStatus::Member;
            $member->left_at = null;
            $member->joined_at = null;
            $member->save();
        }
    }

    private function row(TelegramChat $chat, TelegramParticipant $participant): ?TelegramChatMember
    {
        return TelegramChatMember::query()
            ->where('telegram_chat_id', $chat->id)
            ->where('telegram_participant_id', $participant->id)
            ->lockForUpdate()
            ->first();
    }
}
