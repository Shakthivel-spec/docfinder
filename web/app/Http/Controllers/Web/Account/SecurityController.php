<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MfaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Two-step verification set-up for the signed-in staff member. */
class SecurityController extends Controller
{
    public function __construct(private readonly MfaService $mfa) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('account.security', [
            'enabled' => $user->hasMfa(),
            'required' => $this->mfa->required($user),
            'secret' => $user->hasMfa() ? null : $user->mfa_secret,
            'uri' => $user->hasMfa() ? null : $this->mfa->uri($user),
            'codesLeft' => $this->mfa->recoveryCodesLeft($user),
            'recoveryCodes' => $request->session()->get('recovery_codes_once'),
        ]);
    }

    public function begin(Request $request): RedirectResponse
    {
        if ($request->user()->hasMfa()) {
            return back()->with('error', 'Two-step verification is already on.');
        }
        $this->mfa->begin($request->user());

        return redirect()->route('account.security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = $this->mfa->confirm($request->user(), $data['code']);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => ['That code is not right. Check the time on your phone and try again.']]);
        }

        return redirect()->route('account.security')->with('recovery_codes_once', $codes)->with('success', 'Two-step verification is on.');
    }

    public function recovery(Request $request): RedirectResponse
    {
        $this->reauthenticate($request);

        return redirect()->route('account.security')->with('recovery_codes_once', $this->mfa->regenerateRecoveryCodes($request->user()))
            ->with('success', 'New recovery codes created. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        abort_if($this->mfa->required($request->user()), 403, 'Two-step verification is required for your account and cannot be turned off.');
        $this->reauthenticate($request);
        $this->mfa->disable($request->user());

        return redirect()->route('account.security')->with('success', 'Two-step verification is off.');
    }

    /** Changing the second factor needs the password and a current code: a left-open browser is not enough. */
    private function reauthenticate(Request $request): void
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:32']]);
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['That password is not right.']]);
        }
        if (! $this->mfa->verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => ['That code is not right.']]);
        }
    }
}
