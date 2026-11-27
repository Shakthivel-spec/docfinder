<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserRequest;
use App\Models\Permission;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin accounts and their permissions. Requires the manage_admins permission. */
class AdminUserController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        // A hospital admin sees only their own hospital's admins; the platform super admins are never listed to them.
        $admins = User::query()->role(Role::Admin)->with('permissions')
            ->when($request->user()->scopedHospitalId() !== null, fn ($q) => $q->where('hospital_id', $request->user()->scopedHospitalId())->where('is_super_admin', false))
            ->orderBy('name')->get();

        return view('admin.admins.index', ['admins' => $admins]);
    }

    public function create(): View
    {
        return view('admin.admins.form', ['admin' => null, 'catalog' => $this->grantable(), 'granted' => []] + $this->formLookups());
    }

    public function store(AdminUserRequest $request): RedirectResponse
    {
        $admin = new User($request->safe()->only(['name', 'email']) + ['password' => $request->input('password')]);
        // Never a super admin from the UI; promoting requires direct database access by design.
        $admin->forceFill([
            'role' => Role::Admin, 'status' => UserStatus::Active, 'is_super_admin' => false, 'email_verified_at' => now(), 'must_change_password' => true,
            // A hospital admin can only add admins to their own hospital, whatever the request says.
            'hospital_id' => $request->user()->scopedHospitalId() ?? $request->integer('hospital_id'),
            'admin_role_id' => $request->filled('admin_role_id') ? $request->integer('admin_role_id') : null,
        ])->save();

        $this->syncPermissions($admin, $request->input('permissions', []));
        // The sign-in email plus a link to choose their own password (never the password itself).
        app(\App\Services\AccountMailService::class)->welcomeWithPasswordLink($admin);
        $this->audit->record('admin.created', $admin, new: ['email' => $admin->email, 'permissions' => $request->input('permissions', [])]);

        return redirect()->route('admin.admins.index')->with('success', 'Admin created. They must change their password at first sign in.');
    }

    public function edit(User $admin): View
    {
        $this->assertAdmin($admin);

        return view('admin.admins.form', ['admin' => $admin, 'catalog' => $this->grantable(), 'granted' => Permission::expand($admin->permissions->pluck('key'))] + $this->formLookups());
    }

    public function update(AdminUserRequest $request, User $admin): RedirectResponse
    {
        $this->assertAdmin($admin);
        $this->guardSuperAdmin($request, $admin);

        $before = ['name' => $admin->name, 'email' => $admin->email, 'permissions' => $admin->permissions->pluck('key')->all()];

        $admin->fill($request->safe()->only(['name', 'email']));
        if ($request->filled('password')) {
            $admin->password = $request->input('password');
            $admin->must_change_password = true;
            $admin->tokens()->delete();
        }
        if (! $admin->is_super_admin) {
            $admin->admin_role_id = $request->filled('admin_role_id') ? $request->integer('admin_role_id') : null;
            if ($request->user()->isSuperAdmin() && $request->filled('hospital_id')) {
                $admin->hospital_id = $request->integer('hospital_id');
            }
        }
        $admin->save();

        if (! $admin->is_super_admin) {
            $this->syncPermissions($admin, $request->input('permissions', []));
        }

        $this->audit->record('admin.updated', $admin, $before, ['name' => $admin->name, 'email' => $admin->email, 'permissions' => $request->input('permissions', [])]);

        return redirect()->route('admin.admins.index')->with('success', 'Admin updated.');
    }

    public function toggle(Request $request, User $admin): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('admins.update'), 403);
        $this->assertAdmin($admin);
        abort_if($admin->id === $request->user()->id, 422, 'You cannot deactivate your own account.');
        $this->guardSuperAdmin($request, $admin);

        $next = $admin->isActive() ? UserStatus::Inactive : UserStatus::Active;
        $admin->forceFill(['status' => $next])->save();
        if ($next === UserStatus::Inactive) {
            $admin->tokens()->delete();
        }
        $this->audit->record('admin.'.($next === UserStatus::Active ? 'activated' : 'deactivated'), $admin);

        return back()->with('success', 'Admin account '.($next === UserStatus::Active ? 'activated.' : 'deactivated.'));
    }

    /** Permissions the signed-in admin may hand out: all for a super admin, otherwise only the ones they hold. */
    private function grantable(): array
    {
        $me = auth()->user();

        return $me->isSuperAdmin() ? Permission::CATALOG : array_intersect_key(Permission::CATALOG, array_flip($me->permissionKeys()));
    }

    private function formLookups(): array
    {
        return [
            'hospitals' => auth()->user()->isSuperAdmin() ? \App\Models\Hospital::orderBy('name')->get(['id', 'name']) : collect(),
            'roles' => \App\Models\AdminRole::orderBy('name')->get(['id', 'name']),
        ];
    }

    private function assertAdmin(User $user): void
    {
        abort_unless($user->role === Role::Admin, 404);
    }

    /** Only a super admin may modify another super admin. */
    private function guardSuperAdmin(Request $request, User $target): void
    {
        abort_if($target->is_super_admin && ! $request->user()->is_super_admin, 403, 'Only a super admin can change a super admin account.');
    }

    private function syncPermissions(User $admin, array $keys): void
    {
        $admin->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
    }
}
