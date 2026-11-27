<?php

namespace App\Http\Requests\Admin;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission($this->route('admin') ? 'admins.update' : 'admins.create') ?? false;
    }

    /** @return list<string> */
    private function grantablePermissions(): array
    {
        $user = $this->user();

        return $user->is_super_admin
            ? array_keys(Permission::CATALOG)
            : array_values(array_intersect($user->permissionKeys(), array_keys(Permission::CATALOG)));
    }

    public function rules(): array
    {
        $admin = $this->route('admin');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($admin?->id)],
            'password' => [$admin ? 'nullable' : 'required', Password::min(10)->letters()->numbers()],
            // A super admin picks the hospital; a hospital admin's new admins always join their own hospital.
            'hospital_id' => [$this->user()->isSuperAdmin() && ! $admin?->is_super_admin ? 'required' : 'nullable', 'integer', Rule::exists('hospitals', 'id')],
            'admin_role_id' => ['nullable', 'integer', Rule::exists('admin_roles', 'id')],
            'permissions' => ['nullable', 'array'],
            // Nobody can hand out a permission they do not hold themselves (only the super admin holds them all).
            'permissions.*' => [Rule::in($this->grantablePermissions())],
        ];
    }
}
