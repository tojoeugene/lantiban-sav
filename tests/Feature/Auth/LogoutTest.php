<?php

use App\Domain\Identity\Models\User;

it('invalidates the session and returns to the login page', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['logout-marker' => 'present']);

    // Le marqueur survit à une requête ordinaire : seule l'invalidation l'efface.
    $this->get('/')->assertOk()->assertSessionHas('logout-marker', 'present');

    $this->post(route('logout'))
        ->assertRedirect('/login')
        ->assertSessionMissing('logout-marker');

    $this->assertGuest();

    $this->get('/')->assertRedirect('/login');
});
