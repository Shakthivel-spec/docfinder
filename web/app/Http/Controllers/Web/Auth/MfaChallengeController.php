<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MfaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Second step of a staff sign-in: the password was right, now the authenticator (or a recovery) code. */
class MfaChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const WINDOW_SECONDS = 600;

    public function __construct(private readonly MfaService $mfa) {}

    public function show(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.mfa-challenge') : redirect()->route('admin.login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('admin.login')->with('error', 'Your sign-in expired. Please sign in again.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        if (! $this->mfa->verify($user, $data['code'])) {
            $attempts = (int) $request->session()->increment('mfa.attempts');
            if ($attempts >= self::MAX_ATTEMPTS) {
                $request->session()->forget(['mfa.user_id', 'mfa.remember', 'mfa.started_at', 'mfa.attempts']);

                return redirect()->route('admin.login')->with('error', 'Too many incorrect codes. Please sign in again.');
            }

            throw ValidationException::withMessages(['code' => ['That code is not right. Check your authenticator app and try again, or use a recovery code.']]);
        }

        $remember = (bool) $request->session()->get('mfa.remember');
        $request->session()->forget(['mfa.user_id', 'mfa.remember', 'mfa.started_at', 'mfa.attempts']);

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return $user->must_change_password
            ? redirect()->route('password.force')
            : redirect()->intended(route($user->role->homeRoute()));
    }

    private function pending(Request $request): ?User
    {
        $id = $request->session()->get('mfa.user_id');
        $started = (int) $request->session()->get('mfa.started_at', 0);

        if (! $id || time() - $started > self::WINDOW_SECONDS) {
            return null;
        }

        $user = User::find($id);

        return $user && $user->status->canSignIn() && $user->hasMfa() ? $user : null;
    }
}
