<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission($this->route('patient') ? 'patients.update' : 'patients.create') ?? false;
    }

    public function rules(): array
    {
        $ignoreId = $this->route('patient')?->id; // User model on update, null on create

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($ignoreId)],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/', Rule::unique('users', 'phone')->ignore($ignoreId)],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other', 'prefer_not_to_say'])],
        ];
    }
}
