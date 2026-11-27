<?php

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\StaffSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The three web sign-ins: /admin/login, /doctor/login and /patient/login (route default `portal`), plus the shared sign-out.
 * Each one signs in ONLY accounts of its own role: a patient cannot use the doctor or admin sign-in, a doctor cannot use the
 * patient or admin one, and so on. A role mismatch gets the same message as a wrong password, so the form cannot be used to
 * find out which role an email belongs to.
 */
class LoginController extends Controller
{
    public function show(Request $request): View
    {
        return view('auth.login', ['portal' => $this->portal($request)]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $portal = $this->portal($request);
        $user = User::where('email', strtolower($request->input('email')))->first();

        // One message for unknown account, wrong password and an account of another role: no enumeration.
        $generic = ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);

        if (! User::passwordMatches($user, (string) $request->input('password')) || $user->role !== $portal) {
            throw $generic;
        }

        if (! $user->status->canSignIn()) {
            throw ValidationException::withMessages(['email' => [$user->status === UserStatus::Invited
                ? 'Please finish activating your account using the link in your invitation email.'
                : 'Your account is not active. Please contact support.']]);
        }

        // Two-step verification (if on) and the session itself are handled by the shared last step.
        return app(StaffSignIn::class)->complete($request, $user, $request->boolean('remember'));
    }

    /** Shared sign-out: each role returns to its own sign-in. */
    public function destroy(Request $request): RedirectResponse
    {
        $role = $request->user()?->role;
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route(match ($role) {
            Role::Doctor => 'doctor.login',
            Role::Patient => 'patient.login',
            default => 'admin.login',
        })->with('info', 'You have been signed out.');
    }

    private function portal(Request $request): Role
    {
        return Role::tryFrom((string) $request->route('portal')) ?? Role::Admin;
    }
}
