<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform super admin: issue subscription invoices to hospitals and record payments. Route group is `super`. */
class InvoiceController extends Controller
{
    public function __construct(private readonly SubscriptionBillingService $billing) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['open', 'paid', 'void', 'overdue'])], 'hospital_id' => ['nullable', 'integer']]);

        $query = SubscriptionInvoice::with('hospital')->latest('id')
            ->when($filters['hospital_id'] ?? null, fn ($q, $id) => $q->where('hospital_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $s === 'overdue'
                ? $q->open()->where('due_date', '<', now()->toDateString())
                : $q->where('status', $s));

        return view('admin.invoices.index', [
            'invoices' => $query->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $filters,
            'hospitals' => Hospital::with('plan')->orderBy('name')->get(),
            'outstanding' => (int) SubscriptionInvoice::open()->sum('amount'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hospital_id' => ['required', 'integer', Rule::exists('hospitals', 'id')->whereNull('deleted_at')],
            'months' => ['required', 'integer', 'between:1,12'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $hospital = Hospital::findOrFail($data['hospital_id']);
        $invoice = $this->billing->issue($hospital, (int) $data['months'], isset($data['amount']) ? (int) $data['amount'] : null, $data['notes'] ?? null, $request->user());

        return redirect()->route('admin.invoices.index')->with('success', "Invoice {$invoice->number} issued to {$hospital->name}.");
    }

    public function paid(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(SubscriptionInvoice::METHODS))],
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ]);

        $this->billing->markPaid($invoice, $data['payment_method'], $data['payment_reference'] ?? null, $request->user());

        return back()->with('success', "Invoice {$invoice->number} marked paid. The hospital's subscription was extended.");
    }

    public function void(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $this->billing->void($invoice, $request->user());

        return back()->with('success', "Invoice {$invoice->number} voided.");
    }
}
