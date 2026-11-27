<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Hospital;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hospital subscription billing. The platform administrator issues an invoice for N months of the hospital's plan; once the
 * money is in, marking it paid extends the subscription. `expireDue()` (daily) warns hospitals before their subscription ends
 * and expires it afterwards, which stops new bookings (existing appointments are never touched, see Hospital::subscriptionUsable).
 */
class SubscriptionBillingService
{
    public const REMIND_DAYS = [7, 1];

    public function __construct(private readonly Notifier $notifier, private readonly AuditService $audit, private readonly SettingsService $settings) {}

    /** @throws ValidationException when the hospital has no paid plan or already has an open invoice for that period */
    public function issue(Hospital $hospital, int $months = 1, ?int $amount = null, ?string $notes = null, ?User $by = null): SubscriptionInvoice
    {
        $plan = $hospital->plan;
        if (! $plan) {
            throw ValidationException::withMessages(['plan' => ['Choose a plan for this hospital before invoicing it.']]);
        }
        $amount ??= $plan->price_monthly * $months;
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['This plan is free, so there is nothing to invoice. Enter an amount to override.']]);
        }

        return DB::transaction(function () use ($hospital, $plan, $months, $amount, $notes, $by) {
            // The next period starts the day after the current one ends (or today for a new or lapsed subscription).
            $today = CarbonImmutable::now($this->settings->timezone())->startOfDay();
            $current = $hospital->subscription_ends_at ? CarbonImmutable::instance($hospital->subscription_ends_at)->setTimezone($this->settings->timezone())->startOfDay() : null;
            $start = $current && $current->gte($today) ? $current->addDay() : $today;
            $end = $start->addMonthsNoOverflow($months)->subDay();

            if (SubscriptionInvoice::where('hospital_id', $hospital->id)->open()->whereDate('period_start', $start)->exists()) {
                throw ValidationException::withMessages(['months' => ['There is already an open invoice for that period. Mark it paid or void it first.']]);
            }

            $invoice = SubscriptionInvoice::create([
                'number' => $this->nextNumber(),
                'hospital_id' => $hospital->id, 'subscription_plan_id' => $plan->id, 'plan_name' => $plan->name,
                'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(),
                'amount' => $amount, 'currency' => $this->settings->currency(), 'status' => SubscriptionInvoice::OPEN,
                'due_date' => $today->addDays(7)->toDateString(), 'notes' => $notes, 'created_by' => $by?->id,
            ]);
            $this->audit->record('invoice.issued', $invoice, [], $invoice->only('number', 'hospital_id', 'amount', 'period_start', 'period_end'), $by);

            $this->notifier->send($this->notifier->hospitalAdmins($hospital->id, 'hospital.view'), 'invoice_issued', 'New subscription invoice',
                "Invoice {$invoice->number}: {$invoice->currency} ".number_format($invoice->amount).' for '.$start->format('j M Y').' – '.$end->format('j M Y').'. Due '.$invoice->due_date->format('j M Y').'.',
                ['invoice_id' => $invoice->id, 'route' => '/admin/billing'], "invoice-issued:{$invoice->id}", 60 * 24);

            return $invoice;
        });
    }

    /** Money received: the invoice is paid and the hospital is active until the end of its period. */
    public function markPaid(SubscriptionInvoice $invoice, string $method, ?string $reference = null, ?User $by = null): SubscriptionInvoice
    {
        return DB::transaction(function () use ($invoice, $method, $reference, $by) {
            $invoice = SubscriptionInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status === SubscriptionInvoice::PAID) {
                return $invoice; // idempotent: a double click must not extend the subscription twice
            }
            if ($invoice->status === SubscriptionInvoice::VOID) {
                throw ValidationException::withMessages(['invoice' => ['A void invoice cannot be paid. Issue a new one.']]);
            }

            $invoice->update(['status' => SubscriptionInvoice::PAID, 'paid_at' => now(), 'payment_method' => $method, 'payment_reference' => $reference]);

            $hospital = Hospital::withTrashed()->lockForUpdate()->findOrFail($invoice->hospital_id);
            $end = CarbonImmutable::parse($invoice->period_end->toDateString(), $this->settings->timezone())->endOfDay()->utc();
            $hospital->forceFill([
                'subscription_status' => 'active', 'subscription_plan_id' => $invoice->subscription_plan_id ?? $hospital->subscription_plan_id,
                // Never shorten a subscription by paying an older invoice late.
                'subscription_ends_at' => $hospital->subscription_ends_at && $hospital->subscription_ends_at->gt($end) ? $hospital->subscription_ends_at : $end,
            ])->save();

            $this->audit->record('invoice.paid', $invoice, [], ['number' => $invoice->number, 'method' => $method, 'reference' => $reference, 'ends_at' => $hospital->subscription_ends_at], $by);
            $this->notifier->send($this->notifier->hospitalAdmins($hospital->id, 'hospital.view'), 'invoice_paid', 'Payment received',
                "Thank you. Invoice {$invoice->number} is paid and your subscription is active until ".$hospital->subscription_ends_at->setTimezone($this->settings->timezone())->format('j M Y').'.',
                ['invoice_id' => $invoice->id, 'route' => '/admin/billing'], "invoice-paid:{$invoice->id}", 60 * 24);

            return $invoice->refresh();
        });
    }

    public function void(SubscriptionInvoice $invoice, ?User $by = null): SubscriptionInvoice
    {
        if ($invoice->status === SubscriptionInvoice::PAID) {
            throw ValidationException::withMessages(['invoice' => ['A paid invoice cannot be voided.']]);
        }
        if ($invoice->status === SubscriptionInvoice::OPEN) {
            $invoice->update(['status' => SubscriptionInvoice::VOID]);
            $this->audit->record('invoice.voided', $invoice, [], ['number' => $invoice->number], $by);
        }

        return $invoice;
    }

    /**
     * Daily: remind hospitals whose subscription ends in 7 days / tomorrow, and expire the ones that ended.
     *
     * @return array{reminded: int, expired: int}
     */
    public function expireDue(): array
    {
        $reminded = 0;
        $expired = 0;
        $superAdmins = User::query()->role(Role::Admin)->active()->where('is_super_admin', true)->get();

        foreach (Hospital::query()->whereIn('subscription_status', ['trial', 'active'])->whereNotNull('subscription_ends_at')->get() as $hospital) {
            $ends = $hospital->subscription_ends_at;
            $admins = $this->notifier->hospitalAdmins($hospital->id, 'hospital.view');

            if ($ends->isPast()) {
                $hospital->forceFill(['subscription_status' => 'expired'])->save();
                $this->audit->record('hospital.subscription_expired', $hospital, [], ['ends_at' => $ends], $superAdmins->first());
                $this->notifier->send($admins, 'subscription_expired', 'Subscription ended',
                    'Your subscription has ended, so new bookings are paused. Existing appointments are not affected. Please contact the platform administrator to renew.',
                    ['route' => '/admin/billing'], "sub-expired:{$hospital->id}:{$ends->timestamp}", 60 * 24 * 7);
                $this->notifier->send($superAdmins, 'subscription_expired', 'Hospital subscription ended', "{$hospital->name}'s subscription ended. New bookings are paused until it is renewed.",
                    ['route' => '/admin/invoices'], "sub-expired-super:{$hospital->id}:{$ends->timestamp}", 60 * 24 * 7);
                $expired++;

                continue;
            }

            $daysLeft = (int) now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false);
            if (in_array($daysLeft, self::REMIND_DAYS, true)) {
                $when = $daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days";
                $reminded += $this->notifier->send($admins, 'subscription_ending', 'Subscription ending soon',
                    "Your subscription ends {$when}. Please renew to keep taking bookings.", ['route' => '/admin/billing'], "sub-ending:{$hospital->id}:{$daysLeft}:{$ends->timestamp}", 60 * 24);
            }
        }

        return ['reminded' => $reminded, 'expired' => $expired];
    }

    private function nextNumber(): string
    {
        $prefix = 'INV-'.now()->format('Y').'-';
        $last = SubscriptionInvoice::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
