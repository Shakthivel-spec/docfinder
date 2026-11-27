<?php

namespace Tests\Feature\Web;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Mail\VerificationCodeMail;
use App\Models\Appointment;
use App\Models\Hospital;
use App\Models\Payment;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Public booking on the website: no account, email code, PhonePe web checkout, signed status page. */
class WebBookingTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $hospital;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        $this->hospital = Hospital::create(['name' => 'City Care', 'slug' => 'city', 'city' => 'Chennai', 'status' => 'active', 'subscription_status' => 'active']);
        $this->doctor = $this->doctor(['consultation_fee' => 500]);
        $this->doctor->forceFill(['hospital_id' => $this->hospital->id])->save();
    }

    private function start(): string
    {
        return $this->slot(3, '10:00')->toIso8601String();
    }

    private function details(array $over = []): array
    {
        return array_merge(['doctor' => $this->doctor->id, 'starts_at' => $this->start(), 'name' => 'Guest Patient', 'email' => 'guest@example.com', 'phone' => '+91 90000 12345', 'note' => 'Headache', 'accept_terms' => '1'], $over);
    }

    private function code(): string
    {
        return Mail::sent(VerificationCodeMail::class)->last()->code;
    }

    /** Runs the request step and returns the emailed code. */
    private function requestCode(array $over = []): string
    {
        $this->post('/book/details', $this->details($over))->assertRedirect('/book/verify');

        return $this->code();
    }

    // --- discovery ------------------------------------------------------------

    public function test_a_single_hospital_goes_straight_to_its_doctors_and_several_are_listed(): void
    {
        $this->get('/book')->assertRedirect('/doctors?hospital_id='.$this->hospital->id);

        $other = Hospital::create(['name' => 'Metro Clinic', 'slug' => 'metro', 'status' => 'active', 'subscription_status' => 'active']);
        $d2 = $this->doctor();
        $d2->forceFill(['hospital_id' => $other->id])->save();
        $this->get('/book')->assertOk()->assertSee('Choose a hospital')->assertSee('City Care')->assertSee('Metro Clinic')->assertSee('Step 1 of 4');
    }

    public function test_the_doctor_list_filters_by_hospital(): void
    {
        $other = Hospital::create(['name' => 'Metro Clinic', 'slug' => 'metro', 'status' => 'active', 'subscription_status' => 'active']);
        $d2 = $this->doctor();
        $d2->forceFill(['hospital_id' => $other->id, 'name' => 'Dr Elsewhere'])->save();
        $this->doctor->forceFill(['name' => 'Dr Here'])->save();

        $html = $this->get('/doctors?hospital_id='.$this->hospital->id)->assertOk()->getContent();
        $this->assertStringContainsString('Dr Here', $html);
        $this->assertStringNotContainsString('Dr Elsewhere', $html);
        $this->assertStringContainsString('All hospitals', $html);
    }

    public function test_the_doctor_page_offers_real_booking_not_just_the_app(): void
    {
        $this->get("/doctors/{$this->doctor->id}")->assertOk()->assertSee('Book an appointment')->assertSee(route('booking.details'), false)->assertSee('slotPicker', false);
    }

    // --- details and code ---------------------------------------------------------

    public function test_the_details_page_shows_the_fee_and_rechecks_the_slot(): void
    {
        $this->get('/book/details?'.http_build_query(['doctor' => $this->doctor->id, 'starts_at' => $this->start()]))
            ->assertOk()->assertSee('INR 500')->assertSee('Your details')->assertSee('10:00 AM');

        $this->get('/book/details?'.http_build_query(['doctor' => $this->doctor->id, 'starts_at' => $this->slot(3, '10:07')->toIso8601String()]))
            ->assertRedirect("/doctors/{$this->doctor->id}");
        $this->get('/book/details')->assertRedirect('/doctors');
        $this->get('/book/details?doctor=9999&starts_at=nonsense')->assertRedirect('/doctors');
    }

    public function test_requesting_a_code_books_nothing_and_needs_the_terms(): void
    {
        $this->post('/book/details', $this->details(['accept_terms' => null]))->assertSessionHasErrors('accept_terms');
        $this->post('/book/details', $this->details(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/book/details', $this->details(['phone' => 'abc']))->assertSessionHasErrors('phone');
        Mail::assertNothingSent();

        $this->requestCode();

        $this->assertSame(0, Appointment::count());
        $this->assertSame(0, User::where('email', 'guest@example.com')->count(), 'no account until the code is confirmed');
        $this->get('/book/verify')->assertOk()->assertSee('guest@example.com')->assertSee('Step 4 of 4');
    }

    public function test_the_verify_page_needs_a_started_booking(): void
    {
        $this->get('/book/verify')->assertRedirect('/doctors');
        $this->post('/book/verify', ['code' => '123456'])->assertNotFound();
    }

    // --- confirming ---------------------------------------------------------------

    public function test_the_right_code_books_a_free_appointment_for_a_new_verified_passwordless_patient(): void
    {
        // Payments are off here, so the appointment is confirmed straight away.
        $code = $this->requestCode(['email' => 'free@example.com']);
        $res = $this->post('/book/verify', ['code' => $code]);

        $a = Appointment::firstOrFail();
        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame($this->hospital->id, $a->hospital_id);
        $res->assertRedirect(URL::signedRoute('booking.status', $a));
        $patient = User::where('email', 'free@example.com')->firstOrFail();
        $this->assertSame('patient', $patient->role->value);
        $this->assertNull($patient->password, 'no password: they can set one with Forgot password in the app');
        $this->assertNotNull($patient->email_verified_at);
        $this->assertSame($patient->id, $a->patient_id);
        $this->get(URL::signedRoute('booking.status', $a))->assertOk()->assertSee('Booking confirmed')->assertSee($a->reference);
    }

    public function test_a_wrong_code_books_nothing_and_five_wrong_codes_burn_it(): void
    {
        $code = $this->requestCode();

        foreach (range(1, 5) as $i) {
            $this->post('/book/verify', ['code' => $code === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        }
        $this->post('/book/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame(0, Appointment::count());
    }

    public function test_the_same_confirmation_cannot_book_twice(): void
    {
        $this->doctor->doctorProfile->update(['consultation_fee' => 0]);
        $code = $this->requestCode();

        $this->post('/book/verify', ['code' => $code]);
        $this->post('/book/verify', ['code' => $code])->assertNotFound();

        $this->assertSame(1, Appointment::count());
    }

    public function test_an_existing_patient_is_reused_but_staff_emails_are_refused(): void
    {
        $this->doctor->doctorProfile->update(['consultation_fee' => 0]);
        $existing = $this->patient(['email' => 'known@example.com']);
        $code = $this->requestCode(['email' => 'known@example.com']);
        $this->post('/book/verify', ['code' => $code]);
        $this->assertSame($existing->id, Appointment::firstOrFail()->patient_id);
        $this->assertSame(1, User::where('email', 'known@example.com')->count());

        $this->flushSession();
        $code = $this->requestCode(['email' => $this->doctor->email, 'starts_at' => $this->slot(4, '10:00')->toIso8601String()]);
        $this->post('/book/verify', ['code' => $code])->assertRedirect('/doctors')->assertSessionHas('error');
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_slot_taken_between_the_code_and_the_confirmation_is_refused_politely(): void
    {
        $this->doctor->doctorProfile->update(['consultation_fee' => 0]);
        $code = $this->requestCode();
        app(\App\Services\BookingService::class)->book($this->patient(), $this->doctor, $this->slot(3, '10:00'), \App\Enums\ConsultationMode::Video);

        $this->post('/book/verify', ['code' => $code])->assertRedirect('/doctors')->assertSessionHas('error');
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_hospital_that_stopped_taking_bookings_cannot_be_booked(): void
    {
        $this->hospital->update(['status' => 'inactive']);

        $this->get('/book/details?'.http_build_query(['doctor' => $this->doctor->id, 'starts_at' => $this->start()]))->assertRedirect('/doctors');
        $this->get("/doctors/{$this->doctor->id}")->assertNotFound();
    }

    // --- the booking page is private ----------------------------------------------

    public function test_the_booking_page_only_opens_with_an_untampered_signed_link(): void
    {
        $this->doctor->doctorProfile->update(['consultation_fee' => 0]);
        $this->post('/book/verify', ['code' => $this->requestCode()]);
        $a = Appointment::firstOrFail();

        $this->get("/booking/{$a->id}")->assertForbidden();
        $this->get(URL::signedRoute('booking.status', $a).'x')->assertForbidden();
        $signedForOther = URL::signedRoute('booking.status', ['appointment' => $a->id + 1]);
        $this->get($signedForOther)->assertNotFound();
        $this->post("/booking/{$a->id}/pay")->assertForbidden();
        $this->get("/booking/{$a->id}/return")->assertForbidden();
    }

    // --- payment ------------------------------------------------------------------

    private function paymentsOn(): void
    {
        config(['doctorapp.phonepe.client_id' => 'cid', 'doctorapp.phonepe.client_secret' => 's', 'doctorapp.phonepe.client_version' => '1', 'doctorapp.phonepe.merchant_id' => 'm']);
        app(SettingsService::class)->update(['payments_enabled' => true, 'payment_hold_minutes' => 15]);
    }

    private function fakePhonePe(string $state = 'PENDING', int $amount = 50000): void
    {
        Http::fake([
            '*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 600]),
            '*/checkout/v2/pay' => Http::response(['orderId' => 'OMO9', 'state' => 'PENDING', 'redirectUrl' => 'https://mercury.phonepe.test/pay/abc']),
            '*/checkout/v2/order/*/status*' => Http::response(['state' => $state, 'amount' => $amount, 'paymentDetails' => [['transactionId' => 'T1']]]),
        ]);
    }

    public function test_with_a_fee_the_browser_is_sent_to_phonepe_with_a_signed_return_address(): void
    {
        $this->paymentsOn();
        $this->fakePhonePe();

        $res = $this->post('/book/verify', ['code' => $this->requestCode()]);

        $res->assertRedirect('https://mercury.phonepe.test/pay/abc');
        $a = Appointment::firstOrFail();
        $this->assertSame(AppointmentStatus::PendingPayment, $a->status);
        $p = Payment::firstOrFail();
        $this->assertSame('web', $p->channel);
        Http::assertSent(function ($r) use ($a) {
            if (! str_ends_with($r->url(), '/checkout/v2/pay')) {
                return false;
            }
            $back = $r['paymentFlow']['merchantUrls']['redirectUrl'];

            return $r['amount'] === 50000 && str_contains($back, "/booking/{$a->id}/return") && str_contains($back, 'signature=');
        });
    }

    public function test_coming_back_from_phonepe_proves_nothing_until_the_server_checks(): void
    {
        $this->paymentsOn();
        $this->fakePhonePe('PENDING');
        $this->post('/book/verify', ['code' => $this->requestCode()]);
        $a = Appointment::firstOrFail();

        $this->get(URL::signedRoute('booking.return', $a))->assertRedirect(URL::signedRoute('booking.status', $a));
        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status);
        $this->get(URL::signedRoute('booking.status', $a))->assertSee('Waiting for payment')->assertSee('Try payment again');

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakePhonePe('COMPLETED');
        $this->get(URL::signedRoute('booking.return', $a));

        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $a->fresh()->payment_status);
        $this->get(URL::signedRoute('booking.status', $a))->assertSee('Booking confirmed')->assertSee('Paid');
    }

    public function test_a_failed_payment_can_be_retried_from_the_booking_page(): void
    {
        $this->paymentsOn();
        $this->fakePhonePe('FAILED');
        $this->post('/book/verify', ['code' => $this->requestCode()]);
        $a = Appointment::firstOrFail();
        $this->get(URL::signedRoute('booking.return', $a));
        $this->assertSame(PaymentStatus::Failed, Payment::first()->status);
        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status, 'the slot stays held for a retry');

        $this->post(URL::signedRoute('booking.pay', $a))->assertRedirect('https://mercury.phonepe.test/pay/abc');
        $this->assertSame(2, Payment::count());
    }

    public function test_when_online_payment_is_down_the_page_says_so_plainly(): void
    {
        $this->paymentsOn();
        Http::fake(['*' => Http::response(['code' => 'X', 'message' => 'internal secret'], 500)]);

        $res = $this->post('/book/verify', ['code' => $this->requestCode()]);

        $a = Appointment::firstOrFail();
        $res->assertRedirect(URL::signedRoute('booking.status', $a));
        $page = $this->get(URL::signedRoute('booking.status', $a))->assertSee('Waiting for payment');
        $this->assertStringNotContainsString('internal secret', $page->getContent());
        $this->assertStringNotContainsString('HTTP 500', $page->getContent());
    }

    public function test_an_expired_hold_says_the_slot_was_released(): void
    {
        $this->paymentsOn();
        $this->fakePhonePe();
        $this->post('/book/verify', ['code' => $this->requestCode()]);
        $a = Appointment::firstOrFail();
        $a->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->travel(60)->seconds();
        $this->artisan('appointments:expire-pending');
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakePhonePe('PENDING');
        $this->artisan('appointments:expire-pending');

        $this->get(URL::signedRoute('booking.status', $a))->assertSee('This slot was released');
    }
}
