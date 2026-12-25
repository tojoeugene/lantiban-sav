<?php

namespace App\Domain\Tags\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Tags\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Retire un tag d'un élément, et de lui seul (F13, F18, Q76). Prend
 * l'identifiant, pas un modèle : un tag supprimé entre-temps est déjà retiré.
 * Sans lien à retirer, rien n'est écrit. L'appelant a déjà résolu un élément que
 * l'utilisateur peut modifier (INV-1).
 */
class DetachTag
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $user, Model $element, int $tagId): void
    {
        DB::transaction(function () use ($user, $element, $tagId): void {
            // Verrou partagé : le nom inscrit à l'historique est celui du tag retiré.
            $tag = Tag::query()->whereKey($tagId)->sharedLock()->first();

            if ($tag === null) {
                return;
            }

            $type = $element->getMorphClass();
            $deleted = DB::table('taggables')
                ->where('tag_id', $tag->id)
                ->where('taggable_type', $type)
                ->where('taggable_id', $element->getKey())
                ->delete();

            if ($deleted > 0) {
                $this->activity->record(
                    $user,
                    ActivityAction::from($type.'.tag_removed'),
                    $element,
                    ['tag_id' => $tag->id, 'name' => $tag->name],
                );
            }
        });
    }
}
