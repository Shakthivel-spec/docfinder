<?php

namespace App\Http\Requests\Admin;

use App\Enums\ConsultationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission($this->route('doctor') ? 'doctors.update' : 'doctors.create') ?? false;
    }

    public function rules(): array
    {
        $doctor = $this->route('doctor'); // User model on update, null on create
        $ignoreId = $doctor?->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($ignoreId)],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/', Rule::unique('users', 'phone')->ignore($ignoreId)],
            // Only a super admin chooses the hospital; a hospital admin's doctors always join their own.
            'hospital_id' => [$this->user()->isSuperAdmin() && ! $doctor ? 'required' : 'nullable', 'integer', Rule::exists('hospitals', 'id')->whereNull('deleted_at')],
            'title' => ['nullable', 'string', 'max:32'],
            'specialty_id' => ['required', Rule::exists('specialties', 'id')->whereNull('deleted_at')],
            'qualifications' => ['required', 'string', 'max:255'],
            'experience_years' => ['required', 'integer', 'between:0,70'],
            'bio' => ['nullable', 'string', 'max:3000'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'consultation_fee' => ['required', 'integer', 'min:0', 'max:1000000'],
            'duration_minutes' => ['required', 'integer', 'between:5,240'],
            'buffer_minutes' => ['required', 'integer', 'between:0,120'],
            'consultation_modes' => ['required', 'array', 'min:1'],
            'consultation_modes.*' => [Rule::enum(ConsultationMode::class)],
            'can_manage_availability' => ['nullable', 'boolean'],
            'approval_status' => ['required', Rule::in(['approved', 'pending', 'rejected'])],
            // Profile photo: real image only, bounded size and dimensions. Stored under a random name.
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'default_hours' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['can_manage_availability' => $this->boolean('can_manage_availability')]);
    }
}
