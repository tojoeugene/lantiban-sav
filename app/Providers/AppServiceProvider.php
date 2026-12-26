<?php

namespace App\Providers;

use App\Console\Heartbeat;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Contracts\LinkedMessageAccess;
use App\Domain\Messages\Models\Message;
use App\Domain\Notifications\NotifyConcernedUsers;
use App\Domain\Realtime\BroadcastRealtimeEvents;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\VisibleTicketMessages;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Accès aux messages par un ticket (Q60) : les messages ne dépendent pas des tickets.
        $this->app->bind(LinkedMessageAccess::class, VisibleTicketMessages::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureMorphMap();

        // Seul abonné temps réel aux événements du domaine (Q49 §2).
        Event::subscribe(BroadcastRealtimeEvents::class);
        // Seul abonné qui crée des notifications (AD-4, Q62).
        Event::subscribe(NotifyConcernedUsers::class);

        $this->configureHeartbeat();
    }

    /**
     * Signe de vie de chaque worker, une fois par tour de boucle (Q82). La
     * fonction ne retourne rien : `false` arrêterait le worker.
     */
    protected function configureHeartbeat(): void
    {
        Event::listen(Looping::class, function (Looping $event): void {
            Heartbeat::beat(...explode(',', (string) $event->queue));
        });
    }

    /**
     * Les lignes de l'historique nomment leur sujet par un alias stable
     * (`activity_logs.subject_type`), jamais par un nom de classe.
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'conversation' => Conversation::class,
            'customer' => Customer::class,
            'message' => Message::class,
            'participant' => TelegramParticipant::class,
            'ticket' => Ticket::class,
        ]);
    }

    /**
     * Une porte par permission (R17) : `can:users.manage`, `$user->can('tickets.update')`.
     * Aucune porte ne regarde un nom de rôle (INV-1).
     */
    protected function configureGates(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Pas de règle `uncompromised()` : elle appelle un service externe.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }
}
