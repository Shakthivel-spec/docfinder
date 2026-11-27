<?php

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function forgot(): View
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        app(\App\Services\AccountMailService::class)->sendPasswordLink((string) $request->input('email'));

        // Same response whether or not the address exists.
        return back()->with('success', 'If that email is registered, a reset link is on its way.');
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        $admin = User::where('email', strtolower($request->input('email')))->first()?->role === Role::Admin;

        return $admin
            ? redirect()->route('admin.login')->with('success', 'Your password has been reset. You can sign in now.')
            : redirect()->route('done', 'reset');
    }

    /** Shown to users flagged must_change_password. */
    public function forceForm(Request $request): View|RedirectResponse
    {
        return $request->user()->must_change_password
            ? view('auth.force-password')
            : redirect()->route($request->user()->role->homeRoute());
    }

    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ])->save();

        // Invalidate other browser sessions and API tokens.
        auth()->logoutOtherDevices($request->input('password'));
        $request->user()->tokens()->delete();

        return redirect()->route($request->user()->role->homeRoute())->with('success', 'Your password has been updated.');
    }
}
