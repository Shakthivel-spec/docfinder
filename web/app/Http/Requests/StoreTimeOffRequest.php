<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTimeOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Either a date range (web form) or explicit instants (API). */
    public function rules(): array
    {
        return [
            'from_date' => ['required_without:starts_at', 'nullable', 'date_format:Y-m-d'],
            'to_date' => ['required_without:ends_at', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'starts_at' => ['required_without:from_date', 'nullable', 'date'],
            'ends_at' => ['required_without:to_date', 'nullable', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
