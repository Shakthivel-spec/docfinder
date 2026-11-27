<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\Hospital;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Platform super admin: hospitals, their subscription and their first administrator. Route group is `super`. */
class HospitalController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.hospitals.index', [
            'hospitals' => Hospital::with('plan')->withCount(['doctors', 'admins', 'appointments'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.hospitals.form', ['hospital' => new Hospital(['status' => 'active', 'subscription_status' => 'trial']), 'plans' => SubscriptionPlan::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'admin_password' => ['required', Password::min(10)->letters()->numbers()],
        ]);

        $hospital = DB::transaction(function () use ($data) {
            $hospital = Hospital::create(collect($data)->only(['name', 'email', 'phone', 'address', 'city', 'status', 'subscription_plan_id', 'subscription_status', 'subscription_ends_at'])->all()
                + ['slug' => $this->uniqueSlug($data['name'])]);

            $admin = new User(['name' => $data['admin_name'], 'email' => strtolower($data['admin_email']), 'password' => $data['admin_password']]);
            $admin->forceFill([
                'role' => Role::Admin, 'status' => UserStatus::Active, 'is_super_admin' => false,
                'hospital_id' => $hospital->id, 'email_verified_at' => now(), 'must_change_password' => true,
                'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id'),
            ])->save();

            return $hospital;
        });

        $this->audit->record('hospital.created', $hospital, new: $hospital->only('name', 'status', 'subscription_status'));

        return redirect()->route('admin.hospitals.index')->with('success', "Hospital created. {$data['admin_name']} can sign in with the temporary password and must change it.");
    }

    public function edit(Hospital $hospital): View
    {
        return view('admin.hospitals.form', ['hospital' => $hospital, 'plans' => SubscriptionPlan::orderBy('name')->get()]);
    }

    public function update(Request $request, Hospital $hospital): RedirectResponse
    {
        $original = $hospital->only('name', 'status', 'subscription_plan_id', 'subscription_status', 'subscription_ends_at');
        $hospital->update($request->validate($this->rules()));
        $this->audit->recordChanges('hospital.updated', $hospital, $original);

        return redirect()->route('admin.hospitals.index')->with('success', 'Hospital updated.');
    }

    /** Deactivating a hospital stops new bookings and hides its doctors from patients; existing records are kept. */
    public function toggle(Hospital $hospital): RedirectResponse
    {
        $next = $hospital->status === 'active' ? 'inactive' : 'active';
        $hospital->update(['status' => $next]);
        $this->audit->record('hospital.'.($next === 'active' ? 'activated' : 'deactivated'), $hospital);

        return back()->with('success', 'Hospital '.($next === 'active' ? 'activated.' : 'deactivated. It no longer takes bookings.'));
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'subscription_plan_id' => ['nullable', Rule::exists('subscription_plans', 'id')],
            'subscription_status' => ['required', Rule::in(['trial', 'active', 'expired', 'cancelled'])],
            'subscription_ends_at' => ['nullable', 'date'],
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'hospital';
        $slug = $base;
        for ($i = 2; Hospital::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
