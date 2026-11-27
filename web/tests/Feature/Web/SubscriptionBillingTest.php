<?php

namespace Tests\Feature\Web;

use App\Models\Hospital;
use App\Models\Permission;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SubscriptionBillingService;
use Carbon\CarbonImmutable;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $hospital;

    private Hospital $other;

    private User $super;

    private User $hospitalAdmin;

    private User $otherAdmin;

    private SubscriptionBillingService $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $this->billing = app(SubscriptionBillingService::class);

        $plan = SubscriptionPlan::create(['name' => 'Growth', 'slug' => 'growth', 'price_monthly' => 4999, 'max_doctors' => 20, 'status' => 'active']);
        $this->hospital = Hospital::create(['name' => 'Alpha Hospital', 'slug' => 'alpha', 'status' => 'active', 'subscription_status' => 'trial', 'subscription_plan_id' => $plan->id, 'subscription_ends_at' => now()->addDays(3)]);
        $this->other = Hospital::create(['name' => 'Beta Hospital', 'slug' => 'beta', 'status' => 'active', 'subscription_status' => 'active', 'subscription_plan_id' => $plan->id]);

        $this->super = $this->admin();
        $this->hospitalAdmin = $this->adminOf($this->hospital);
        $this->otherAdmin = $this->adminOf($this->other);
    }

    private function adminOf(Hospital $h): User
    {
        $a = $this->admin(false);
        $a->forceFill(['hospital_id' => $h->id])->save();
        $a->permissions()->sync(Permission::whereIn('key', ['hospital.view', 'hospital.update'])->pluck('id'));

        return $a;
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    public function test_issuing_an_invoice_bills_plan_price_times_months_and_numbers_it(): void
    {
        $invoice = $this->billing->issue($this->hospital, 3, null, null, $this->super);

        $this->assertSame(4999 * 3, $invoice->amount);
        $this->assertSame('open', $invoice->status);
        $this->assertSame('INV-'.now()->format('Y').'-0001', $invoice->number);
        $this->assertSame('Growth', $invoice->plan_name);
        // The trial ends in 3 days, so the paid period starts the day after and covers three months.
        $this->assertSame(CarbonImmutable::now('Asia/Kolkata')->addDays(3)->addDay()->toDateString(), $invoice->period_start->toDateString());
        $this->assertSame(CarbonImmutable::parse($invoice->period_start->toDateString())->addMonthsNoOverflow(3)->subDay()->toDateString(), $invoice->period_end->toDateString());
        $this->assertSame('INV-'.now()->format('Y').'-0002', $this->billing->issue($this->other, 1)->number);
        $this->assertTrue($this->hospitalAdmin->notifications()->where('data->kind', 'invoice_issued')->exists());
    }

    public function test_a_free_plan_or_no_plan_cannot_be_invoiced_but_an_amount_can_override(): void
    {
        $this->hospital->update(['subscription_plan_id' => null]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->billing->issue($this->hospital->fresh());
    }

    public function test_override_amount_and_duplicate_period_protection(): void
    {
        $free = SubscriptionPlan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'status' => 'active']);
        $this->other->update(['subscription_plan_id' => $free->id]);

        $invoice = $this->billing->issue($this->other->fresh(), 1, 1500);
        $this->assertSame(1500, $invoice->amount);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->billing->issue($this->other->fresh(), 1, 1500); // same period, still open
    }

    public function test_marking_paid_extends_the_subscription_once_and_never_shortens_it(): void
    {
        $invoice = $this->billing->issue($this->hospital, 1);
        $end = CarbonImmutable::parse($invoice->period_end->toDateString(), 'Asia/Kolkata')->endOfDay()->utc();

        $this->billing->markPaid($invoice, 'upi', 'UPI-123', $this->super);
        $this->billing->markPaid($invoice, 'upi', 'UPI-123', $this->super); // double click

        $h = $this->hospital->fresh();
        $this->assertSame('active', $h->subscription_status);
        $this->assertSame($end->toIso8601String(), CarbonImmutable::instance($h->subscription_ends_at)->toIso8601String());
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('UPI-123', $invoice->fresh()->payment_reference);
        $this->assertTrue($this->hospitalAdmin->notifications()->where('data->kind', 'invoice_paid')->exists());

        // Paying a second (later) invoice extends from the first period's end; paying an older one late never shortens it.
        $second = $this->billing->issue($h, 1);
        $this->assertSame($invoice->period_end->copy()->addDay()->toDateString(), $second->period_start->toDateString());
        $this->billing->markPaid($second, 'cash');
        $extended = $this->hospital->fresh()->subscription_ends_at;
        $this->assertTrue($extended->gt($end));
    }

    public function test_void_invoices_cannot_be_paid_and_paid_ones_cannot_be_voided(): void
    {
        $void = $this->billing->issue($this->hospital, 1);
        $this->billing->void($void);
        $this->assertSame('void', $void->fresh()->status);
        try {
            $this->billing->markPaid($void->fresh(), 'cash');
            $this->fail('a void invoice must not be payable');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('trial', $this->hospital->fresh()->subscription_status);
        }

        $paid = $this->billing->issue($this->hospital, 1);
        $this->billing->markPaid($paid, 'cash');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->billing->void($paid->fresh());
    }

    public function test_the_daily_job_reminds_then_expires_and_expiry_stops_bookings(): void
    {
        $this->hospital->update(['subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(7)]);
        $r = $this->billing->expireDue();
        $this->assertSame(1, $r['reminded']);
        $this->assertSame(0, $r['expired']);
        $this->assertTrue($this->hospitalAdmin->notifications()->where('data->kind', 'subscription_ending')->exists());
        $this->assertSame(0, $this->otherAdmin->notifications()->count(), 'another hospital is never told');

        $this->hospital->update(['subscription_ends_at' => now()->subHour()]);
        $this->assertTrue($this->hospital->fresh()->subscriptionUsable(), 'an "active" status with a past end date is only cut off by the job');
        $r = $this->billing->expireDue();

        $this->assertSame(1, $r['expired']);
        $this->assertSame('expired', $this->hospital->fresh()->subscription_status);
        $this->assertFalse($this->hospital->fresh()->isActive());
        $this->assertFalse(Hospital::bookable()->whereKey($this->hospital->id)->exists());
        $this->assertTrue($this->hospitalAdmin->notifications()->where('data->kind', 'subscription_expired')->exists());
        $this->assertTrue($this->super->notifications()->where('data->kind', 'subscription_expired')->exists());

        // Paying renews it and bookings resume.
        $this->billing->markPaid($this->billing->issue($this->hospital->fresh(), 1), 'bank_transfer');
        $this->assertTrue(Hospital::bookable()->whereKey($this->hospital->id)->exists());
    }

    public function test_the_artisan_command_runs(): void
    {
        $this->hospital->update(['subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);

        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->assertSame('expired', $this->hospital->fresh()->subscription_status);
    }

    public function test_super_admin_issues_and_settles_invoices_from_the_console(): void
    {
        $this->as($this->super)->get('/admin/invoices')->assertOk()->assertSee('Issue an invoice');
        $this->post('/admin/invoices', ['hospital_id' => $this->hospital->id, 'months' => 2])->assertRedirect('/admin/invoices');
        $invoice = SubscriptionInvoice::firstOrFail();
        $this->get('/admin/invoices')->assertOk()->assertSee($invoice->number)->assertSee('Alpha Hospital');
        $this->get('/admin/invoices?status=open&hospital_id='.$this->hospital->id)->assertOk()->assertSee($invoice->number);
        $this->get('/admin/invoices?status=paid')->assertOk()->assertDontSee($invoice->number);

        $this->post("/admin/invoices/{$invoice->id}/paid", [])->assertSessionHasErrors('payment_method');
        $this->post("/admin/invoices/{$invoice->id}/paid", ['payment_method' => 'bank_transfer', 'payment_reference' => 'NEFT-9'])->assertSessionHas('success');
        $this->assertSame('paid', $invoice->fresh()->status);

        $this->post('/admin/invoices', ['hospital_id' => $this->hospital->id, 'months' => 0])->assertSessionHasErrors('months');
        $this->post('/admin/invoices', ['hospital_id' => 99999, 'months' => 1])->assertSessionHasErrors('hospital_id');
    }

    public function test_hospital_admins_cannot_manage_invoices_and_see_only_their_own(): void
    {
        $mine = $this->billing->issue($this->hospital, 1);
        $theirs = $this->billing->issue($this->other, 1);

        $this->as($this->hospitalAdmin);
        $this->get('/admin/invoices')->assertForbidden();
        $this->post('/admin/invoices', ['hospital_id' => $this->hospital->id, 'months' => 1])->assertForbidden();
        $this->post("/admin/invoices/{$mine->id}/paid", ['payment_method' => 'cash'])->assertForbidden();
        $this->post("/admin/invoices/{$mine->id}/void")->assertForbidden();
        $this->assertSame('open', $mine->fresh()->status);

        $this->get('/admin/billing')->assertOk()->assertSee($mine->number)->assertDontSee($theirs->number);
        $this->get("/admin/billing/{$mine->id}")->assertOk()->assertSee('Alpha Hospital')->assertSee('4,999');
        $this->get("/admin/billing/{$theirs->id}")->assertNotFound();
    }

    public function test_patients_and_doctors_cannot_reach_billing(): void
    {
        $invoice = $this->billing->issue($this->hospital, 1);
        foreach ([$this->patient(), $this->doctor()] as $user) {
            $this->as($user)->get('/admin/billing')->assertForbidden();
            $this->get("/admin/billing/{$invoice->id}")->assertForbidden();
            $this->get('/admin/invoices')->assertForbidden();
        }
    }

    public function test_navigation_shows_invoices_to_the_platform_and_billing_to_hospitals(): void
    {
        $this->assertStringContainsString('Invoices', $this->as($this->super)->get('/admin')->assertOk()->getContent());
        $html = $this->as($this->hospitalAdmin)->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('Billing', $html);
        $this->assertStringNotContainsString('href="'.url('/admin/invoices').'"', $html);
    }
}
