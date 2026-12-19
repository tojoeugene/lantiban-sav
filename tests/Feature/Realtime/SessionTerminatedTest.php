<?php

use App\Domain\Identity\Actions\DeactivateUser;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Realtime\Events\ConversationUpdate;
use App\Domain\Realtime\Events\SessionTerminated;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * Coupure d'une session désactivée (Q49 §7, E03-REQ-62, R30).
 */

it('broadcasts session.terminated on the personal channel once when an admin deactivates an account', function () {
    Event::fake([ConversationUpdate::class, SessionTerminated::class]);
    actingAsRole(RoleName::Admin);
    $agent = User::factory()->withRole(RoleName::Agent)->create();

    $this->delete(route('admin.users.activation.destroy', $agent))->assertRedirect(route('admin.users.index'));

    Event::assertDispatchedTimes(SessionTerminated::class, 1);
    Event::assertDispatched(SessionTerminated::class, function (SessionTerminated $event) use ($agent): bool {
        expect(array_map(fn ($channel): string => $channel->name, $event->broadcastOn()))->toBe(["private-user.{$agent->id}"])
            ->and($event->broadcastAs())->toBe('session.terminated')
            ->and($event->broadcastWith())->toBe(['type' => 'session.terminated', 'id' => $agent->id]);

        return true;
    });
});

it('refuses the personal channel to the deactivated account afterwards', function () {
    Event::fake([ConversationUpdate::class, SessionTerminated::class]);
    useReverbBroadcaster();
    actingAsRole(RoleName::Admin);
    $agent = User::factory()->withRole(RoleName::Agent)->create();

    $this->delete(route('admin.users.activation.destroy', $agent));

    auth()->forgetGuards();
    $this->actingAs($agent->refresh());
    // Le middleware `web` (EnsureUserIsActive) renvoie le compte désactivé à la connexion.
    authorizeChannel("user.{$agent->id}")->assertRedirect(route('login'));
});

it('broadcasts nothing when the deactivation is refused', function () {
    Event::fake([ConversationUpdate::class, SessionTerminated::class]);
    $admin = actingAsRole(RoleName::Admin);

    // Soi-même (le seul administrateur actif aussi).
    $this->delete(route('admin.users.activation.destroy', $admin))->assertSessionHasErrors('user');

    // Dernier administrateur actif, par un compte déjà inactif.
    $lastAdmin = User::factory()->admin()->create();
    $disabledAdmin = User::factory()->admin()->inactive()->create();
    $admin->forceFill(['is_active' => false])->save();
    expect(fn () => app(DeactivateUser::class)->handle($disabledAdmin, $lastAdmin))->toThrow(ValidationException::class);

    Event::assertNotDispatched(SessionTerminated::class);
});

it('shows the deactivated-account text on the login page only for the right query', function () {
    inertiaGet('/login?compte=desactive')
        ->assertOk()
        ->assertJsonPath('component', 'auth/Login')
        ->assertJsonPath('props.status', 'Votre compte a été désactivé.');

    inertiaGet('/login?compte=x')->assertOk()->assertJsonPath('props.status', null);
    inertiaGet('/login')->assertOk()->assertJsonPath('props.status', null);
});
