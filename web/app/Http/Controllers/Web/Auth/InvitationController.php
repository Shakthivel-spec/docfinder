<?php

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DoctorAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Account activation (doctor or patient added by an admin) via the signed link in the invitation email. Reached only through the
 * `signed` middleware (tamper-proof, expiring) and only while the account is still "invited".
 */
class InvitationController extends Controller
{
    public function show(Request $request, User $user, DoctorAccountService $doctors): View
    {
        $this->guardInvitation($request, $user, $doctors);

        return view('auth.invitation', ['doctor' => $user]);
    }

    public function accept(Request $request, User $user, DoctorAccountService $doctors): RedirectResponse
    {
        $this->guardInvitation($request, $user, $doctors);

        $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
            'accept_terms' => ['accepted'],
        ]);

        $doctors->acceptInvitation($user, $request->input('password'));

        return redirect()->route('done', 'activated');
    }

    private function guardInvitation(Request $request, User $user, DoctorAccountService $doctors): void
    {
        // Single use and revocable: dead once activated, once superseded by a newer invitation, or once the
        // doctor's email changed (the nonce is rotated in each case).
        abort_unless($doctors->invitationIsCurrent($user, $request->query('n')), 410, 'This invitation link is no longer valid.');
    }
}
