<?php

namespace Tests\Feature;

use App\Enums\ConsultationMode;
use App\Events\PaymentOutcome;
use App\Models\Payment;
use App\Services\BookingService;
use App\Support\AfterResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Notification sending never runs inside the HTTP request that triggered it (when the queue is `sync`). */
class AfterResponseTest extends TestCase
{
    use RefreshDatabase;

    /** Pretends the application is serving an HTTP request instead of running in the console/test runner. */
    private function asHttpRequest(): void
    {
        $app = $this->app;
        $prop = new \ReflectionProperty($app, 'isRunningInConsole');
        $prop->setAccessible(true);
        $prop->setValue($app, false);
    }

    public function test_work_runs_immediately_in_the_console_and_in_tests(): void
    {
        $ran = false;
        AfterResponse::run(function () use (&$ran) {
            $ran = true;
        });

        $this->assertTrue($ran);
    }

    public function test_in_an_http_request_on_the_sync_queue_work_waits_until_the_response_is_sent(): void
    {
        config(['queue.default' => 'sync']);
        $this->asHttpRequest();
        $ran = false;

        AfterResponse::run(function () use (&$ran) {
            $ran = true;
        });
        $this->assertFalse($ran, 'not inside the request');

        $this->app->terminate(); // what Laravel does after the response has been sent
        $this->assertTrue($ran);
    }

    public function test_with_a_real_queue_driver_the_worker_does_the_sending_so_nothing_is_deferred(): void
    {
        config(['queue.default' => 'database']);
        $this->asHttpRequest();
        $ran = false;

        AfterResponse::run(function () use (&$ran) {
            $ran = true;
        });

        $this->assertTrue($ran);
    }

    public function test_a_payment_confirmation_notifies_only_after_the_response_in_an_http_request(): void
    {
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);
        $payment = Payment::create([
            'appointment_id' => $a->id, 'patient_id' => $patient->id, 'hospital_id' => $a->hospital_id, 'provider' => 'phonepe', 'channel' => 'app',
            'merchant_order_id' => 'DA-TEST-1', 'amount' => 500, 'currency' => 'INR', 'status' => \App\Enums\PaymentStatus::Paid, 'verified_at' => now(),
        ]);
        $patient->notifications()->delete();
        config(['queue.default' => 'sync']);
        $this->asHttpRequest();

        PaymentOutcome::dispatch($payment, 'paid');
        $this->assertSame(0, $patient->notifications()->count(), 'the request is not held up by sending');

        $this->app->terminate();
        $this->assertSame(1, $patient->notifications()->where('data->kind', 'payment_success')->count());
    }
}
