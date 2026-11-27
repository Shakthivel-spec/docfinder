<?php

namespace App\Http\Requests\Admin;

use App\Enums\ConsultationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_settings') ?? false;
    }

    public function rules(): array
    {
        return [
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'default_duration_minutes' => ['required', 'integer', 'between:5,240'],
            'advance_booking_days' => ['required', 'integer', 'between:1,365'],
            'min_notice_minutes' => ['required', 'integer', 'between:0,10080'],
            'cancellation_deadline_hours' => ['required', 'integer', 'between:0,720'],
            'reschedule_deadline_hours' => ['required', 'integer', 'between:0,720'],
            'max_reschedules' => ['required', 'integer', 'between:0,20'],
            'join_minutes_before' => ['required', 'integer', 'between:0,120'],
            'join_grace_minutes' => ['required', 'integer', 'between:0,240'],
            'enabled_modes' => ['required', 'array', 'min:1'],
            'enabled_modes.*' => [Rule::enum(ConsultationMode::class)],
            'payments_enabled' => ['nullable', 'boolean'],
            'payment_hold_minutes' => ['required', 'integer', 'between:5,1440'],
            'retention_notification_logs_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'retention_audit_logs_days' => ['required', 'integer', 'min:0', 'max:3650'],
        ];
    }

    /** @return array<string, mixed> typed values ready for SettingsService::update() */
    public function settings(): array
    {
        $data = $this->validated();
        $data['payments_enabled'] = $this->boolean('payments_enabled');
        $data['currency'] = strtoupper($data['currency']);
        $data['enabled_modes'] = array_values($data['enabled_modes']);

        return $data;
    }
}
