<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A hospital admin's own hospital: contact details and hospital-specific settings. Never another hospital. */
class HospitalProfileController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function edit(Request $request): View
    {
        return view('admin.hospital-profile', ['hospital' => $this->hospital($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'default_fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $original = $hospital->only('name', 'email', 'phone', 'address', 'city');
        $settings = $hospital->settings ?? [];
        $settings['default_fee'] = $data['default_fee'] ?? null;
        $hospital->update(collect($data)->except('default_fee')->all() + ['settings' => $settings]);
        $this->audit->recordChanges('hospital.profile_updated', $hospital, $original);

        return back()->with('success', 'Hospital details saved.');
    }

    private function hospital(Request $request)
    {
        // Super admins have no hospital of their own: they manage hospitals under Hospitals.
        abort_if($request->user()->isSuperAdmin() || ! $request->user()->hospital_id, 404);

        return $request->user()->hospital()->firstOrFail();
    }
}
