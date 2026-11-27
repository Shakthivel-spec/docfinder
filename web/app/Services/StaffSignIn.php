<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The last step of every staff web sign-in, whichever way the person proved who they are (password or Google / Microsoft).
 * Two-step verification still applies after a social sign-in: the identity provider replaces the password, not the second factor.
 */
class StaffSignIn
{
    public function complete(Request $request, User $user, bool $remember = false, bool $viaProvider = false): RedirectResponse
    {
        if ($user->hasMfa()) {
            $request->session()->regenerate();
            $request->session()->put(['mfa.user_id' => $user->id, 'mfa.remember' => $remember, 'mfa.started_at' => time(), 'mfa.attempts' => 0]);

            return redirect()->route('admin.login.mfa');
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate(); // prevent session fixation
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        // A temporary password must be replaced; a Google / Microsoft sign-in never used it.
        if ($user->must_change_password && ! $viaProvider) {
            return redirect()->route('password.force');
        }

        return redirect()->intended(route($user->role->homeRoute()));
    }
}
