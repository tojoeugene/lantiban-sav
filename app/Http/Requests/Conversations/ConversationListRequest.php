<?php

namespace App\Http\Requests\Conversations;

use App\Domain\Conversations\Enums\ConversationKind;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Messages\Queries\ConversationThread;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paramètres d'URL de la boîte de conversations. Aucune erreur de validation :
 * une valeur invalide compte comme absente (Q44 §5), jamais une page d'erreur.
 * La route est protégée par `can:conversations.view`.
 */
class ConversationListRequest extends FormRequest
{
    private const ID_PATTERN = '/^[1-9]\d{0,17}$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }

    public function filters(): ConversationFilters
    {
        $priorities = [];
        foreach (explode(',', $this->queryString(ConversationFilters::KEY_PRIORITY) ?? '') as $value) {
            $priority = ConversationPriority::tryFrom($value);

            if ($priority !== null) {
                $priorities[] = $priority;
            }
        }

        return new ConversationFilters(
            kind: ConversationKind::tryFrom($this->queryString(ConversationFilters::KEY_KIND) ?? ''),
            teamId: $this->queryId(ConversationFilters::KEY_TEAM),
            agentId: $this->queryId(ConversationFilters::KEY_AGENT),
            unassigned: $this->queryString(ConversationFilters::KEY_UNASSIGNED) === '1',
            status: ConversationStatus::tryFrom($this->queryString(ConversationFilters::KEY_STATUS) ?? ''),
            priorities: $priorities,
        );
    }

    /**
     * Nombre de blocs de 50 messages demandés (`fil`), 1 par défaut.
     */
    public function threadBlocks(): int
    {
        $value = $this->queryString('fil');

        if ($value === null || preg_match('/^[1-9]\d*$/', $value) !== 1) {
            return 1;
        }

        // Au-delà du plafond (Q44 §7) : ramené au plafond, jamais une erreur ; le cast
        // d'un très grand nombre sature à PHP_INT_MAX.
        return min((int) $value, ConversationThread::MAX_BLOCKS);
    }

    private function queryString(string $key): ?string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : null;
    }

    private function queryId(string $key): ?int
    {
        $value = $this->queryString($key);

        return $value !== null && preg_match(self::ID_PATTERN, $value) === 1 ? (int) $value : null;
    }
}
