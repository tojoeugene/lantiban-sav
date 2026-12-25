<?php

namespace App\Http\Controllers;

use App\Domain\Activity\Queries\SubjectHistory;
use App\Domain\Customers\Actions\CreateCustomer;
use App\Domain\Customers\Actions\UpdateCustomer;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Queries\ListCustomers;
use App\Domain\Customers\Queries\RelatedConversations;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tags\Queries\ElementTags;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Queries\CustomerTickets;
use App\Http\Presenters\Customers\CustomerHistoryPresenter;
use App\Http\Presenters\Customers\CustomerPresenter;
use App\Http\Presenters\Tickets\TicketPresenter;
use App\Http\Requests\Customers\CustomerListRequest;
use App\Http\Requests\Customers\CustomerRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fiches clients (F12, Q50, Q54). Les pages sont visibles de tout utilisateur
 * connecté (`customers.view`) ; les écritures exigent `customers.manage`, par
 * la route (403 avant toute validation, INV-1). Les conversations liées
 * passent par `Conversation::visibleTo` (R17).
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerPresenter $presenter,
        private readonly TicketPresenter $tickets,
    ) {}

    public function index(CustomerListRequest $request, ListCustomers $list): Response
    {
        $user = $this->user($request);
        $name = $request->name();
        $page = $list->handle($name);

        // Une page au-delà de la dernière ne doit pas faire croire à une liste vide.
        if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
            $query = ($name === null ? [] : [CustomerListRequest::KEY_NAME => $name])
                + ($page->lastPage() > 1 ? ['page' => $page->lastPage()] : []);

            throw new HttpResponseException(redirect()->to($request->url().($query === [] ? '' : '?'.http_build_query($query))));
        }

        return Inertia::render('customers/Index', [
            'customers' => $this->presenter->page($page),
            'filters' => ['nom' => $name],
            'can' => ['manage' => $user->hasPermission(Permission::CustomersManage)],
        ]);
    }

    public function show(
        Request $request,
        RelatedConversations $related,
        CustomerTickets $customerTickets,
        ElementTags $elementTags,
        SubjectHistory $history,
        CustomerHistoryPresenter $historyPresenter,
        Customer $customer,
    ): Response {
        $user = $this->user($request);
        $identities = $this->presenter->identities($customer);

        $conversations = $related->handle(
            $user,
            Perimeter::for($user),
            array_column($identities, 'id'),
        );

        return Inertia::render('customers/Show', [
            'customer' => $this->presenter->customer($customer),
            'identities' => $identities,
            'conversations' => $this->presenter->conversations($conversations),
            // Tickets du périmètre dont la fiche est le client (Q55 §8).
            'tickets' => $this->tickets->rows($customerTickets->handle($user, Perimeter::for($user), $customer)),
            'can' => ['manage' => $user->hasPermission(Permission::CustomersManage)],
            'tags' => fn (): array => $elementTags->handle($customer),
            // Les 50 dernières actions de la fiche, visibles de qui la voit (Q66).
            'history' => fn (): array => $historyPresenter->present($history->handle($customer)),
        ]);
    }

    public function store(CustomerRequest $request, CreateCustomer $create): RedirectResponse
    {
        $participant = $request->filled('participant_id')
            ? TelegramParticipant::query()->findOrFail($request->integer('participant_id'))
            : null;

        $customer = $create->handle($this->user($request), $request->fields(), $participant);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client créé.']);

        // Créée depuis un dialogue « Lier à un client » : on reste sur la page d'origine.
        return $participant === null ? to_route('customers.show', $customer) : back();
    }

    public function update(CustomerRequest $request, Customer $customer, UpdateCustomer $update): RedirectResponse
    {
        $update->handle($this->user($request), $customer, $request->fields());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client enregistré.']);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user;
    }
}
