<?php

namespace App\Domain\Mentions\Queries;

use App\Domain\Mentions\ParticipantToken;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Participants qu'une réponse peut mentionner (Q65, Q75) : les membres présents
 * d'un groupe déjà vus par l'application, sans les bots ni le compte de service
 * « Telegram ». Une discussion privée n'en a aucun. Rien n'est demandé à
 * Telegram ; les droits de l'auteur relèvent de l'appelant.
 */
class MentionableParticipants
{
    private const TELEGRAM_SERVICE_ACCOUNT = 777000;

    private const WITHOUT_USERNAME = "sans nom d'utilisateur";

    public function __construct(private readonly ParticipantToken $token) {}

    /**
     * Par nom. `detail` porte `@nom_utilisateur` ou son absence, suivie de
     * l'identifiant Telegram pour des homonymes sans nom d'utilisateur.
     *
     * @return list<array{id: int, name: string, token: string, detail: string}>
     */
    public function list(TelegramChat $chat): array
    {
        $rows = $this->present($chat)?->get() ?? new Collection;
        $rows = $rows->map(fn (TelegramParticipant $participant): array => [
            'participant' => $participant,
            'name' => $this->token->name($participant),
        ]);
        $counts = $rows->countBy(fn (array $row): string => mb_strtolower($row['name']));

        return array_values($rows
            ->sortBy([
                fn (array $a, array $b): int => Str::lower(Str::ascii($a['name'])) <=> Str::lower(Str::ascii($b['name'])),
                fn (array $a, array $b): int => $a['participant']->id <=> $b['participant']->id,
            ])
            ->map(function (array $row) use ($counts): array {
                ['participant' => $participant, 'name' => $name] = $row;
                $token = $this->token->for($participant);
                $detail = $token;

                if (! str_starts_with($token, '@')) {
                    $detail = $counts[mb_strtolower($name)] > 1
                        ? self::WITHOUT_USERNAME.' · ID '.$participant->telegram_user_id
                        : self::WITHOUT_USERNAME;
                }

                return ['id' => $participant->id, 'name' => $name, 'token' => $token, 'detail' => $detail];
            })
            ->all());
    }

    /**
     * Ceux de ces participants qui peuvent être mentionnés, indexés par leur
     * identifiant local.
     *
     * @param  list<int>  $ids
     * @return Collection<int, TelegramParticipant>
     */
    public function resolve(TelegramChat $chat, array $ids): Collection
    {
        return ($this->present($chat)?->whereKey(array_values(array_unique($ids)))->get() ?? new Collection)->keyBy('id');
    }

    /**
     * Vrai si chacun de ces participants peut être mentionné.
     *
     * @param  list<int>  $ids
     */
    public function allows(TelegramChat $chat, array $ids): bool
    {
        return $this->resolve($chat, $ids)->count() === count(array_unique($ids));
    }

    /**
     * @return Builder<TelegramParticipant>|null nul hors d'un groupe
     */
    private function present(TelegramChat $chat): ?Builder
    {
        if ($chat->type !== ChatType::Group && $chat->type !== ChatType::Supergroup) {
            return null;
        }

        return TelegramParticipant::query()
            ->where('is_bot', false)
            ->where('telegram_user_id', '!=', self::TELEGRAM_SERVICE_ACCOUNT)
            ->whereIn('id', TelegramChatMember::query()
                ->select('telegram_participant_id')
                ->where('telegram_chat_id', $chat->id)
                ->whereNull('left_at'));
    }
}
