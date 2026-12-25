<?php

use App\Http\Controllers\Admin\BotController;
use App\Http\Controllers\Admin\BotTokenController;
use App\Http\Controllers\Admin\BotVerificationController;
use App\Http\Controllers\Admin\CannedResponseController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\UserActivationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserPasswordController;
use App\Http\Controllers\AssignConversationController;
use App\Http\Controllers\AssignTicketController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ConversationStateController;
use App\Http\Controllers\ConversationTicketController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerIdentityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ElementTagController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ReplyController;
use App\Http\Controllers\TicketCommentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/*
 * Connexion et déconnexion par e-mail (F01). Aucune inscription, aucune
 * vérification d'e-mail, aucune réinitialisation ni confirmation de mot de
 * passe (Q05) : les routes de Fortify ne sont pas chargées.
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    // Charge de l'équipe (F17, Q22, Q69) : permission `workload.view` (403),
    // puis équipe suivie par l'utilisateur, sinon 404 ; jamais un nom de rôle (INV-1).
    Route::middleware('can:workload.view')->group(function () {
        Route::get('/charge', WorkloadController::class)->name('workload');
    });

    // Notifications (F15, Q72) : aucune permission, mais chacun les siennes ;
    // celle d'un autre est introuvable (404). Un GET ne marque rien comme lu.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/ouvrir', [NotificationController::class, 'open'])
        ->where('notification', '[0-9]{1,18}')
        ->name('notifications.open');
    Route::post('/notifications/lues', [NotificationController::class, 'readAll'])->name('notifications.read_all');

    // Boîte de conversations (F06, R17) : permission `conversations.view` (403),
    // puis périmètre dans le contrôleur (404) ; jamais un nom de rôle (INV-1).
    Route::middleware('can:conversations.view')->group(function () {
        Route::get('/conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])
            ->where('conversation', '[0-9]{1,18}')
            ->name('conversations.show');

        // Réponses (F07) : permission `messages.reply` (403), puis périmètre (404).
        Route::middleware('can:messages.reply')->group(function () {
            Route::post('/conversations/{conversation}/reponses', [ReplyController::class, 'store'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.replies.store');
            Route::post('/conversations/{conversation}/reponses/{message}/reessayer', [ReplyController::class, 'retry'])
                ->where(['conversation' => '[0-9]{1,18}', 'message' => '[0-9]{1,18}'])
                ->name('conversations.replies.retry');
        });

        // Notes internes (F08) : permission `notes.create` (403), puis périmètre (404).
        Route::middleware('can:notes.create')->group(function () {
            Route::post('/conversations/{conversation}/notes', [NoteController::class, 'store'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.notes.store');
        });

        // Statut et priorité (F06, R25) : permission `conversations.update` (403),
        // puis périmètre (404), puis valeur de l'énumération (422).
        Route::middleware('can:conversations.update')->group(function () {
            Route::put('/conversations/{conversation}/statut', [ConversationStateController::class, 'updateStatus'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.status.update');
            Route::put('/conversations/{conversation}/priorite', [ConversationStateController::class, 'updatePriority'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.priority.update');
        });

        // Affectation (F11, Q61) : la requête exige l'une des permissions de
        // réaffectation (403), qu'aucun `can:` ne sait dire, puis périmètre
        // (404), politique (403) et saisie (422). « M'affecter » a la sienne.
        Route::put('/conversations/{conversation}/affectation', [AssignConversationController::class, 'update'])
            ->where('conversation', '[0-9]{1,18}')
            ->name('conversations.assignment.update');
        Route::middleware('can:conversations.self_assign')->group(function () {
            Route::post('/conversations/{conversation}/affectation/moi', [AssignConversationController::class, 'self'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.assignment.self');
        });

        // Tickets depuis la conversation (F09, R31, Q56) : permission
        // `tickets.create` ou `tickets.attach_messages` (403), puis périmètre de
        // la conversation et du ticket (404), puis la saisie (422).
        Route::middleware('can:tickets.create')->group(function () {
            Route::post('/conversations/{conversation}/tickets', [ConversationTicketController::class, 'store'])
                ->where('conversation', '[0-9]{1,18}')
                ->name('conversations.tickets.store');
        });
        Route::middleware('can:tickets.attach_messages')->group(function () {
            Route::post('/conversations/{conversation}/tickets/{ticket}/messages', [ConversationTicketController::class, 'attachMessages'])
                ->where(['conversation' => '[0-9]{1,18}', 'ticket' => '[0-9]{1,18}'])
                ->name('conversations.tickets.messages.store');
        });
    });

    // Clients et participants (F12, R17) : visibles de tout utilisateur connecté
    // (`customers.view`) ; créer, modifier, lier et délier demandent
    // `customers.manage` (403 avant toute validation). Jamais un nom de rôle (INV-1).
    Route::middleware('can:customers.view')->group(function () {
        Route::get('/clients', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/clients/{customer}', [CustomerController::class, 'show'])
            ->where('customer', '[0-9]{1,18}')
            ->name('customers.show');
        Route::get('/participants/{participant}', [ParticipantController::class, 'show'])
            ->where('participant', '[0-9]{1,18}')
            ->name('participants.show');

        Route::middleware('can:customers.manage')->group(function () {
            Route::post('/clients', [CustomerController::class, 'store'])->name('customers.store');
            Route::put('/clients/{customer}', [CustomerController::class, 'update'])
                ->where('customer', '[0-9]{1,18}')
                ->name('customers.update');
            Route::post('/clients/{customer}/identites', [CustomerIdentityController::class, 'store'])
                ->where('customer', '[0-9]{1,18}')
                ->name('customers.identities.store');
            Route::delete('/clients/{customer}/identites/{participant}', [CustomerIdentityController::class, 'destroy'])
                ->where(['customer' => '[0-9]{1,18}', 'participant' => '[0-9]{1,18}'])
                ->name('customers.identities.destroy');
        });
    });

    // Tickets (F09, F10, R17) : permission `tickets.view` (403) ; créer demande
    // `tickets.create` (403 avant toute validation). Tout accès à un ticket passe
    // par `Ticket::visibleTo` : inconnu ou hors périmètre, 404 (INV-1).
    Route::middleware('can:tickets.view')->group(function () {
        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
            ->where('ticket', '[0-9]{1,18}')
            ->name('tickets.show');

        Route::middleware('can:tickets.create')->group(function () {
            Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
        });

        // Affectation (F11, Q61, Q71) : la requête et le contrôleur exigent
        // l'une des deux permissions (403), qu'aucun `can:` ne sait dire, puis
        // périmètre (404), politique (403) et saisie (422).
        Route::put('/tickets/{ticket}/affectation', [AssignTicketController::class, 'update'])
            ->where('ticket', '[0-9]{1,18}')
            ->name('tickets.assignment.update');
        Route::post('/tickets/{ticket}/affectation/moi', [AssignTicketController::class, 'self'])
            ->where('ticket', '[0-9]{1,18}')
            ->name('tickets.assignment.self');

        // Modifier et changer le statut (F09, F10, Q57) : permission (403) avant tout.
        Route::middleware('can:tickets.update')->group(function () {
            Route::put('/tickets/{ticket}', [TicketController::class, 'update'])
                ->where('ticket', '[0-9]{1,18}')
                ->name('tickets.update');
        });
        // Commentaires internes (F09, R32, Q58) : permission (403) avant tout ;
        // ni modification ni suppression en V1.
        Route::middleware('can:tickets.comment')->group(function () {
            Route::post('/tickets/{ticket}/commentaires', [TicketCommentController::class, 'store'])
                ->where('ticket', '[0-9]{1,18}')
                ->name('tickets.comments.store');
        });
        Route::middleware('can:tickets.change_status')->group(function () {
            Route::put('/tickets/{ticket}/statut', [TicketController::class, 'updateStatus'])
                ->where('ticket', '[0-9]{1,18}')
                ->name('tickets.status.update');
        });
    });

    // Tags d'un élément (F13, R17, Q66) : permission `tags.apply` (403), puis
    // périmètre de l'élément (404), puis la saisie.
    Route::middleware('can:tags.apply')->group(function () {
        Route::post('/{element}/{id}/tags', [ElementTagController::class, 'store'])
            ->where(['element' => 'conversations|tickets|clients|participants', 'id' => '[0-9]{1,18}'])
            ->name('elements.tags.store');
        Route::delete('/{element}/{id}/tags/{tag}', [ElementTagController::class, 'destroy'])
            ->where(['element' => 'conversations|tickets|clients|participants', 'id' => '[0-9]{1,18}', 'tag' => '[0-9]{1,18}'])
            ->name('elements.tags.destroy');
    });

    // Fichiers reçus (F19, Q47 §6) : aucun `can:` ici. L'accès est celui de
    // `Attachment::visibleTo` (conversation lisible, ou message lié à un ticket
    // visible, R17, Q60) ; tout refus est un 404 (INV-1).
    Route::get('/pieces-jointes/{attachment}', [AttachmentController::class, 'download'])
        ->where('attachment', '[0-9]{1,18}')
        ->name('attachments.download');
    Route::get('/pieces-jointes/{attachment}/apercu', [AttachmentController::class, 'preview'])
        ->where('attachment', '[0-9]{1,18}')
        ->name('attachments.preview');

    // Administration des comptes et des équipes (F02, R17) : permission
    // `users.manage`, jamais un nom de rôle (INV-1).
    Route::middleware('can:users.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/utilisateurs', [UserController::class, 'index'])->name('users.index');
        Route::post('/utilisateurs', [UserController::class, 'store'])->name('users.store');
        Route::put('/utilisateurs/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/utilisateurs/{user}/mot-de-passe', [UserPasswordController::class, 'store'])
            ->name('users.password.store');
        Route::post('/utilisateurs/{user}/activation', [UserActivationController::class, 'store'])
            ->name('users.activation.store');
        Route::delete('/utilisateurs/{user}/activation', [UserActivationController::class, 'destroy'])
            ->name('users.activation.destroy');

        Route::post('/equipes', [TeamController::class, 'store'])->name('teams.store');
        Route::put('/equipes/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::post('/equipes/{team}/membres/{user}', [TeamMemberController::class, 'store'])
            ->name('teams.members.store');
        Route::delete('/equipes/{team}/membres/{user}', [TeamMemberController::class, 'destroy'])
            ->name('teams.members.destroy');
    });

    // Gestion des tags (F13, Q15) : permission `tags.manage`, jamais un nom de rôle.
    Route::middleware('can:tags.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
        Route::post('/tags', [TagController::class, 'store'])->name('tags.store');
        Route::put('/tags/{tag}', [TagController::class, 'update'])
            ->where('tag', '[0-9]{1,18}')
            ->name('tags.update');
        Route::delete('/tags/{tag}', [TagController::class, 'destroy'])
            ->where('tag', '[0-9]{1,18}')
            ->name('tags.destroy');
    });

    // Réponses prédéfinies (F16, Q14, Q67) : permission `canned_responses.manage`,
    // jamais un nom de rôle. S'en servir se décide dans la boîte de conversations.
    Route::middleware('can:canned_responses.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reponses', [CannedResponseController::class, 'index'])->name('canned-responses.index');
        Route::post('/reponses', [CannedResponseController::class, 'store'])->name('canned-responses.store');
        Route::put('/reponses/{cannedResponse}', [CannedResponseController::class, 'update'])
            ->where('cannedResponse', '[0-9]{1,18}')
            ->name('canned-responses.update');
        Route::delete('/reponses/{cannedResponse}', [CannedResponseController::class, 'destroy'])
            ->where('cannedResponse', '[0-9]{1,18}')
            ->name('canned-responses.destroy');
    });

    // Bots Telegram (F03, R17) : permission `bots.manage`, jamais un nom de rôle.
    Route::middleware('can:bots.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/bots', [BotController::class, 'index'])->name('bots.index');
        Route::post('/bots', [BotController::class, 'store'])->name('bots.store');
        Route::put('/bots/{bot}', [BotController::class, 'update'])->name('bots.update');
        Route::put('/bots/{bot}/token', [BotTokenController::class, 'update'])->name('bots.token.update');
        Route::post('/bots/{bot}/verification', [BotVerificationController::class, 'store'])
            ->name('bots.verification.store');
    });
});
