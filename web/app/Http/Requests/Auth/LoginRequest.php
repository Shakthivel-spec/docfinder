<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Which door the client used (mobile role picker). Never trusted: the account's real role must match.
            'role' => ['nullable', 'string', 'in:admin,patient,doctor'],
            'device_name' => ['nullable', 'string', 'max:100'], // API clients
            'remember' => ['nullable', 'boolean'],
            // Authenticator or recovery code, for accounts with two-step verification (API clients; the web asks on its own page).
            'otp' => ['nullable', 'string', 'max:32'],
        ];
    }
}
