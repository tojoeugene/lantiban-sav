<?php

// E01-REQ-01 : aucune inscription, vérification d'e-mail, réinitialisation
// ni confirmation de mot de passe (F01, Q05).

it('answers 404 to removed pages, in French', function (string $uri) {
    $this->get($uri)
        ->assertNotFound()
        ->assertSeeText('Page introuvable.')
        ->assertSeeText('Retour au tableau de bord');
})->with([
    '/register',
    '/forgot-password',
    '/reset-password/x',
    '/verify-email',
    '/user/confirm-password',
    '/two-factor-challenge',
    '/settings/profile',
]);

it('answers 404 to removed form submissions', function (string $uri) {
    $this->post($uri, ['email' => 'someone@example.com'])->assertNotFound();
})->with([
    '/register',
    '/forgot-password',
    '/reset-password',
]);
