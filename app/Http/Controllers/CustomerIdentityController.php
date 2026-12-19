<?php

namespace App\Http\Controllers;

use App\Domain\Customers\Actions\LinkIdentity;
use App\Domain\Customers\Actions\UnlinkIdentity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Http\Requests\Customers\CustomerIdentityRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Lien entre une fiche et une identité Telegram (F12, Q50 §3). Routes
 * protégées par `can:customers.manage` (403 avant toute validation, INV-1).
 */
class CustomerIdentityController extends Controller
{
    public function store(CustomerIdentityRequest $request, Customer $customer, LinkIdentity $link): RedirectResponse
    {
        $participant = TelegramParticipant::query()->findOrFail($request->participantId());

        $link->handle($this->user($request), $customer, $participant);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Identité liée.']);

        return back();
    }

    public function destroy(Request $request, Customer $customer, TelegramParticipant $participant, UnlinkIdentity $unlink): RedirectResponse
    {
        $unlink->handle($this->user($request), $customer, $participant);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Identité déliée.']);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user;
    }
}
