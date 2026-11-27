<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Subscription plans offered to hospitals (super admin). A plan can cap the number of doctors. */
class PlanController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.plans.index', ['plans' => SubscriptionPlan::withCount('hospitals')->orderBy('price_monthly')->get()]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new SubscriptionPlan(['status' => 'active', 'price_monthly' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $plan = SubscriptionPlan::create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]);
        $this->audit->record('plan.created', $plan, new: $plan->only('name', 'price_monthly', 'max_doctors'));

        return redirect()->route('admin.plans.index')->with('success', 'Plan created.');
    }

    public function edit(SubscriptionPlan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $original = $plan->only('name', 'price_monthly', 'max_doctors', 'status');
        $plan->update($this->validated($request));
        $this->audit->recordChanges('plan.updated', $plan, $original);

        return redirect()->route('admin.plans.index')->with('success', 'Plan updated.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'price_monthly' => ['required', 'integer', 'min:0', 'max:10000000'],
            'max_doctors' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'features' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);
        $data['features'] = collect(preg_split('/\r?\n/', (string) ($data['features'] ?? '')))->map('trim')->filter()->values()->all();

        return $data;
    }
}
