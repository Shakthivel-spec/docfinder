<?php

namespace App\Http\Requests;

use App\Enums\ConsultationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPatient() ?? false;
    }

    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'doctor')],
            'starts_at' => ['required', 'date'],
            'mode' => ['required', Rule::enum(ConsultationMode::class)],
            'note' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** Header takes precedence so API clients can retry safely without touching the payload. */
    public function idempotencyKey(): ?string
    {
        return $this->header('Idempotency-Key') ?: $this->input('idempotency_key');
    }
}
