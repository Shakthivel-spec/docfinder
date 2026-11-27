<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Payment overview and online-payment transactions. Appointment payment state is separate from appointment status.
 * Every list and action is confined to the admin's own hospital (a super admin sees all).
 */
class PaymentController extends Controller
{
    public function index(Request $request, SettingsService $settings): View
    {
        $request->validate(['status' => ['nullable', Rule::enum(PaymentStatus::class)]]);
        $admin = $request->user();

        $appointments = Appointment::query()->visibleToAdmin($admin)->with(['patient', 'doctor', 'payments'])
            ->where('payment_status', '!=', PaymentStatus::NotRequired->value)
            ->when($request->query('status'), fn (Builder $q, $s) => $q->where('payment_status', $s))
            ->latest('id')->paginate($this->perPage($request, 20))->withQueryString();

        // Online (PhonePe) transactions: one row per payment attempt, newest first.
        $transactions = Payment::query()->where('provider', 'phonepe')
            ->whereHas('appointment', fn (Builder $a) => $a->visibleToAdmin($admin))
            ->with(['appointment.patient', 'appointment.doctor'])
            ->when($request->query('status'), fn (Builder $q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(10, pageName: 'tx')->withQueryString();

        return view('admin.payments.index', [
            'appointments' => $appointments,
            'transactions' => $transactions,
            'enabled' => $settings->paymentsEnabled(),
            'filters' => $request->only('status'),
            'timezone' => $settings->timezone(),
        ]);
    }

    /** Refund a paid online payment through PhonePe (full amount unless a smaller one is given). */
    public function refund(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'amount' => ['nullable', 'integer', 'min:1']]);

        try {
            $payments->refund($payment, $data['amount'] ?? null, $data['reason'], $request->user());
        } catch (PaymentGatewayException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', 'Refund requested. Its status updates here as PhonePe processes it.');
    }

    /** Asks PhonePe for the latest state of this payment (and its refund, if any). */
    public function refresh(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $payments->verify($payment, 'admin');
        $payments->refreshRefund($payment->refresh(), 'admin');

        return back()->with('success', 'Status refreshed.');
    }
}
