<?php

namespace App\Http\Requests;

use App\Enums\SessionOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // AppointmentPolicy@recordOutcome
    }

    public function rules(): array
    {
        return [
            'outcome' => ['required', Rule::enum(SessionOutcome::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'no_show_reason' => ['nullable', 'required_if:outcome,no_show', 'string', 'max:255'],
        ];
    }
}
