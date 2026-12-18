<?php

namespace App\Domain\Conversations\Queries;

use App\Domain\Conversations\Enums\ConversationKind;

/**
 * Filtres de la liste des conversations, déjà validés (Q44 §5) : une valeur
 * invalide est devenue absente avant d'arriver ici. Les clés d'URL sont
 * définies ici une seule fois.
 */
final readonly class ConversationFilters
{
    public const KEY_KIND = 'type';

    public const KEY_TEAM = 'equipe';

    public const KEY_AGENT = 'agent_id';

    public const KEY_UNASSIGNED = 'non_affectees';

    public function __construct(
        public ?ConversationKind $kind = null,
        public ?int $teamId = null,
        public ?int $agentId = null,
        public bool $unassigned = false,
    ) {}

    public function isEmpty(): bool
    {
        return $this->kind === null && $this->teamId === null && $this->agentId === null && ! $this->unassigned;
    }

    /**
     * Paramètres d'URL des seuls filtres actifs, pour les liens de pagination.
     *
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        return array_filter([
            self::KEY_KIND => $this->kind?->value,
            self::KEY_TEAM => $this->teamId,
            self::KEY_AGENT => $this->agentId,
            self::KEY_UNASSIGNED => $this->unassigned ? '1' : null,
        ], fn (string|int|null $value): bool => $value !== null);
    }
}
