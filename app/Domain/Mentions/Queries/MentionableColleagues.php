<?php

namespace App\Domain\Mentions\Queries;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Collègues qu'un auteur peut mentionner sur un élément (Q64, Q74) : les comptes
 * actifs, sauf lui, que la politique `view` de l'élément accepte (permission et
 * périmètre `visibleTo`, AD-2). Aucune seconde règle de visibilité n'est écrite
 * ici : la politique se pose compte par compte, assumé pour quelques agents et
 * payé seulement à l'ouverture du menu ou à l'ajout.
 */
class MentionableColleagues
{
    /**
     * Par nom ; `detail` porte les équipes des seuls homonymes, suivies du rôle
     * quand les équipes ne les distinguent pas (Q74).
     *
     * @return list<array{id: int, name: string, detail: string|null}>
     */
    public function list(User $author, Model $element): array
    {
        $colleagues = $this->visibleAmong($this->others($author), $element);
        $counts = $colleagues->countBy(fn (User $user): string => mb_strtolower($user->name));
        $homonyms = $colleagues->filter(fn (User $user): bool => $counts[mb_strtolower($user->name)] > 1);
        $homonyms->load('teams');
        // Même nom et mêmes équipes (ou aucune) : indiscernables sans le rôle.
        $key = fn (User $user): string => mb_strtolower($user->name)."\n".$this->teamNames($user);
        $same = $homonyms->countBy($key);

        return array_values($colleagues->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'detail' => match (true) {
                ! $homonyms->contains($user) => null,
                $same[$key($user)] > 1 => implode(' · ', array_filter([$this->teamNames($user), $user->role->name->label()])),
                default => $this->teamNames($user),
            },
        ])->all());
    }

    /**
     * Vrai si chacun de ces comptes peut être mentionné.
     *
     * @param  list<int>  $userIds
     */
    public function allows(User $author, Model $element, array $userIds): bool
    {
        $userIds = array_values(array_unique($userIds));

        return $this->visibleAmong($this->others($author)->whereKey($userIds), $element)->count() === count($userIds);
    }

    /**
     * @return Builder<User>
     */
    private function others(User $author): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereKeyNot($author->id)
            ->with('role')
            ->orderByRaw('lower(name)')
            ->orderBy('id');
    }

    /**
     * @param  Builder<User>  $query
     * @return Collection<int, User>
     */
    private function visibleAmong(Builder $query, Model $element): Collection
    {
        return $query->get()->filter(fn (User $user): bool => $user->can('view', $element))->values();
    }

    private function teamNames(User $user): ?string
    {
        $names = $user->teams->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', ');

        return $names === '' ? null : $names;
    }
}
