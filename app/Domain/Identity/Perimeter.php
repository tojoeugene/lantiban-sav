<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;

/**
 * Périmètre d'un utilisateur (AD-2, R17) : accès global quand il détient la
 * permission `*.view_all`, sinon la liste de ses équipes. Les scopes
 * `visibleTo` des modules s'appuieront sur cette seule classe.
 */
final class Perimeter
{
    /** @var list<int>|null */
    private ?array $teamIds = null;

    private function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function globalFor(Permission $viewAll): bool
    {
        return $this->user->hasPermission($viewAll);
    }

    /**
     * @return list<int>
     */
    public function teamIds(): array
    {
        if ($this->teamIds === null) {
            $this->teamIds = [];

            foreach ($this->user->teams()->pluck('teams.id') as $id) {
                $this->teamIds[] = (int) $id;
            }
        }

        return $this->teamIds;
    }
}
