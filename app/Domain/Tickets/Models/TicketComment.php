<?php

namespace App\Domain\Tickets\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Models\Mention;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commentaire interne d'un ticket (F09, R32, Q58). Jamais un message : aucune
 * direction, aucun statut d'envoi, aucun identifiant Telegram (INV-2). Écrit
 * par `AddTicketComment` seulement (`forceCreate`) ; il ne touche pas le
 * ticket (pas de `$touches`).
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $user_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $author
 * @property-read Collection<int, Mention> $mentions
 * @property-read Ticket $ticket
 */
class TicketComment extends Model
{
    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Mentions enregistrées, par position dans le texte (R18).
     *
     * @return HasMany<Mention, $this>
     */
    public function mentions(): HasMany
    {
        return $this->hasMany(Mention::class)->orderBy('offset');
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
