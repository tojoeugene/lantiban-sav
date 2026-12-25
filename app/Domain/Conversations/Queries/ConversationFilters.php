<?php

namespace App\Domain\Conversations\Queries;

use App\Domain\Conversations\Enums\ConversationKind;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;

/**
 * Filtres de la liste des conversations, déjà validés (Q44 §5, Q68) : une
 * valeur invalide est devenue absente avant d'arriver ici. Les clés d'URL sont
 * définies ici une seule fois.
 */
final readonly class ConversationFilters
{
    public const KEY_KIND = 'type';

    public const KEY_TEAM = 'equipe';

    public const KEY_AGENT = 'agent_id';

    public const KEY_UNASSIGNED = 'non_affectees';

    public const KEY_STATUS = 'statut';

    public const KEY_PRIORITY = 'priorite';

    /** @var list<ConversationPriority> */
    public array $priorities;

    /**
     * @param  list<ConversationPriority>  $priorities  dédoublonnées, dans l'ordre de l'énumération
     */
    public function __construct(
        public ?ConversationKind $kind = null,
        public ?int $teamId = null,
        public ?int $agentId = null,
        public bool $unassigned = false,
        public ?ConversationStatus $status = null,
        array $priorities = [],
    ) {
        $this->priorities = array_values(array_filter(
            ConversationPriority::cases(),
            fn (ConversationPriority $priority): bool => in_array($priority, $priorities, true),
        ));
    }

    public function isEmpty(): bool
    {
        return $this->toQuery() === [];
    }

    /**
     * Paramètres d'URL des seuls filtres actifs, pour les liens de pagination
     * et ceux du tableau de bord.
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
            self::KEY_STATUS => $this->status?->value,
            self::KEY_PRIORITY => $this->priorities === []
                ? null
                : implode(',', array_map(fn (ConversationPriority $priority): string => $priority->value, $this->priorities)),
        ], fn (string|int|null $value): bool => $value !== null);
    }
}
