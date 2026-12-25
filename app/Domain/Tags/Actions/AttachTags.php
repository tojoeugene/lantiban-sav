<?php

namespace App\Domain\Tags\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Tags\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applique des tags existants à un élément (F13, F18, Q66, Q76) : menu « + Tag »
 * et création d'un ticket. L'appelant a déjà résolu un élément que
 * l'utilisateur peut modifier (INV-1). Les tags sont lus avec un verrou
 * partagé : une suppression simultanée attend, ou le tag manque et tout est
 * refusé. Une ligne d'historique seulement par lien réellement ajouté, dans
 * l'ordre des noms.
 */
class AttachTags
{
    public const UNKNOWN = 'Choisissez un tag de la liste.';

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  list<int>  $tagIds
     *
     * @throws ValidationException
     */
    public function handle(User $user, Model $element, array $tagIds): void
    {
        $tagIds = array_values(array_unique($tagIds));

        DB::transaction(function () use ($user, $element, $tagIds): void {
            $tags = Tag::query()
                ->whereKey($tagIds)
                ->orderByRaw('lower(name)')
                ->orderBy('id')
                ->sharedLock()
                ->get();

            if ($tags->count() !== count($tagIds)) {
                throw ValidationException::withMessages(['tag_ids' => self::UNKNOWN]);
            }

            $type = $element->getMorphClass();
            $action = ActivityAction::from($type.'.tag_added');

            foreach ($tags as $tag) {
                $inserted = DB::table('taggables')->insertOrIgnore([
                    'tag_id' => $tag->id,
                    'taggable_type' => $type,
                    'taggable_id' => $element->getKey(),
                ]);

                if ($inserted > 0) {
                    $this->activity->record($user, $action, $element, ['tag_id' => $tag->id, 'name' => $tag->name]);
                }
            }
        });
    }
}
