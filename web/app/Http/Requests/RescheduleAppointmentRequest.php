<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is enforced by AppointmentPolicy@reschedule
    }

    public function rules(): array
    {
        return ['starts_at' => ['required', 'date']];
    }
}
