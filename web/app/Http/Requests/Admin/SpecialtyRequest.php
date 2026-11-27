<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SpecialtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_specialties') ?? false;
    }

    public function rules(): array
    {
        $id = $this->route('specialty')?->id;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('specialties', 'name')->ignore($id)],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ];
    }
}
