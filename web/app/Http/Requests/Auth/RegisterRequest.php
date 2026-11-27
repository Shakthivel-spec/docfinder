<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The timezone is a hidden convenience field filled in by the browser. An unrecognised value must never
     * block someone from signing up, so it is dropped (the platform timezone is used instead).
     */
    protected function prepareForValidation(): void
    {
        $tz = $this->input('timezone');
        if (! is_string($tz) || ! in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            $this->merge(['timezone' => null]);
        }
    }

    /**
     * Note there is deliberately no `role` rule: registration always creates a patient.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
            'accept_terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return ['accept_terms.accepted' => 'You must accept the Terms of Service and Privacy Policy to continue.'];
    }
}
