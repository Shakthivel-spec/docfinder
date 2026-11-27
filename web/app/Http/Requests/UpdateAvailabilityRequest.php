<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $time = ['required', 'date_format:H:i'];
        // A window may run to midnight: "24:00" is accepted as an END time only.
        $end = ['required', 'regex:/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/'];

        return [
            'hours' => ['present', 'array', 'max:50'],
            'hours.*.weekday' => ['required', 'integer', 'between:0,6'],
            'hours.*.start_time' => $time,
            'hours.*.end_time' => $end,
            'acknowledge_conflicts' => ['nullable', 'boolean'],
            'breaks' => ['nullable', 'array', 'max:50'],
            'breaks.*.weekday' => ['required', 'integer', 'between:0,6'],
            'breaks.*.start_time' => $time,
            'breaks.*.end_time' => $end,
        ];
    }
}
