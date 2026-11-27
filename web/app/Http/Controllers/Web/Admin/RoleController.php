<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\Permission;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Configurable roles: a named permission matrix (module x view/create/update/delete) for admin accounts. */
class RoleController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.roles.index', ['roles' => AdminRole::withCount(['permissions', 'users'])->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.roles.form', ['role' => new AdminRole, 'granted' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = AdminRole::create(['key' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'name' => $data['name'], 'description' => $data['description'] ?? null]);
        $this->sync($role, $data['permissions'] ?? []);
        $this->audit->record('role.created', $role, new: ['name' => $role->name, 'permissions' => $data['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('success', 'Role created.');
    }

    public function edit(AdminRole $role): View
    {
        return view('admin.roles.form', ['role' => $role, 'granted' => $role->permissions()->pluck('key')->all()]);
    }

    public function update(Request $request, AdminRole $role): RedirectResponse
    {
        $data = $this->validated($request);
        $before = ['name' => $role->name, 'permissions' => $role->permissions()->pluck('key')->all()];
        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $this->sync($role, $data['permissions'] ?? []);
        $this->audit->record('role.updated', $role, $before, ['name' => $role->name, 'permissions' => $data['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('success', 'Role updated. It applies to everyone with this role immediately.');
    }

    public function destroy(AdminRole $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'Built-in roles can be edited but not deleted.');
        }
        if ($role->users()->exists()) {
            return back()->with('error', 'This role is still assigned to admins. Reassign them first.');
        }
        $role->delete();
        $this->audit->record('role.deleted', null, old: ['name' => $role->name]);

        return back()->with('success', 'Role deleted.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(array_keys(Permission::CATALOG))],
        ]);
    }

    /** @param list<string> $keys */
    private function sync(AdminRole $role, array $keys): void
    {
        $role->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
    }
}
