<?php

namespace App\Domain\Tickets\Models;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ticket SAV (F09, R28). L'équipe et le responsable ne s'écrivent que par le
 * service de `app/Domain/Assignments` (INV-7) : ils sont absents de `Fillable`.
 *
 * @property int $id
 * @property string $ticket_number
 * @property int|null $customer_id
 * @property int|null $conversation_id
 * @property string $title
 * @property string|null $description
 * @property TicketStatus $status
 * @property TicketPriority $priority
 * @property int|null $team_id
 * @property int|null $assigned_user_id
 * @property int $created_by
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Team|null $team
 * @property-read User|null $assignee
 * @property-read Customer|null $customer
 * @property-read User $requester
 * @property-read Conversation|null $conversation
 */
#[Fillable(['ticket_number', 'customer_id', 'title', 'description', 'status', 'priority', 'due_at', 'created_by', 'resolved_at', 'closed_at'])]
#[UseFactory(TicketFactory::class)]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'due_at' => 'immutable_date',
            'resolved_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Messages liés (R31, Q56) : jamais une note interne, tous de la
     * conversation du ticket. Les liens s'écrivent par `TicketMessageLinks`.
     *
     * @return BelongsToMany<Message, $this>
     */
    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(Message::class, 'ticket_messages');
    }

    /**
     * Commentaires internes (R32, Q58) : jamais des messages. Ils s'écrivent
     * par `AddTicketComment` seulement.
     *
     * @return HasMany<TicketComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    /**
     * Tickets que l'utilisateur peut lire (AD-2, R17, Q25) : tous avec
     * `tickets.view_all`, aucun sans `tickets.view`, sinon ceux de ses
     * équipes, ceux qui lui sont affectés et ceux qu'il a demandés. Seule
     * source de visibilité des tickets : liste, détail et fiche client.
     *
     * @param  Builder<Ticket>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, ?Perimeter $perimeter = null): void
    {
        $perimeter ??= Perimeter::for($user);

        if ($perimeter->globalFor(Permission::TicketsViewAll)) {
            return;
        }

        if (! $user->hasPermission(Permission::TicketsView)) {
            $query->whereRaw('false');

            return;
        }

        $query->where(fn (Builder $q) => $q
            ->whereIn('tickets.team_id', $perimeter->teamIds())
            ->orWhere('tickets.assigned_user_id', $user->id)
            ->orWhere('tickets.created_by', $user->id));
    }

    /**
     * Tickets « en retard » (Q29, AD-15, INV-5) : échéance avant aujourd'hui,
     * jour calendaire du fuseau d'affichage, et ni résolu ni fermé. Seul
     * calcul de « en retard » : jamais une colonne ni une copie côté client.
     *
     * @param  Builder<Ticket>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $today = CarbonImmutable::now((string) config('sav.display_timezone'))->toDateString();

        $query->whereNotNull('tickets.due_at')
            ->where('tickets.due_at', '<', $today)
            ->whereNotIn('tickets.status', [TicketStatus::Resolved->value, TicketStatus::Closed->value]);
    }
}
