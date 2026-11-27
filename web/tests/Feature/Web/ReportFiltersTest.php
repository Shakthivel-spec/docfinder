<?php

namespace Tests\Feature\Web;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Hospital;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reports: every filter works, the export honours them, and a hospital admin can never widen their own scope. */
class ReportFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $a;

    private Hospital $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        app(SettingsService::class)->update(['payments_enabled' => true]);
        $this->a = Hospital::create(['name' => 'Alpha', 'slug' => 'alpha', 'status' => 'active', 'subscription_status' => 'active']);
        $this->b = Hospital::create(['name' => 'Beta', 'slug' => 'beta', 'status' => 'active', 'subscription_status' => 'active']);
    }

    private function book(Hospital $h, string $doctorName, int $day, string $hm = '10:00')
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['hospital_id' => $h->id, 'name' => $doctorName])->save();

        return app(BookingService::class)->book($this->patient(), $doctor, $this->slot($day, $hm), ConsultationMode::Video);
    }

    /** Report rows only (the HTML page also lists every doctor in its filter dropdown). */
    private function rows(array $q = []): string
    {
        return $this->get('/admin/reports?'.http_build_query(array_merge(['from' => '2026-11-01', 'to' => '2026-11-30', 'export' => 'csv'], $q)))->assertOk()->getContent();
    }

    private function report(array $q = []): string
    {
        return $this->get('/admin/reports?'.http_build_query(array_merge(['from' => '2026-11-01', 'to' => '2026-11-30'], $q)))->assertOk()->getContent();
    }

    public function test_the_hospital_filter_narrows_the_report_for_a_super_admin(): void
    {
        $this->book($this->a, 'Dr Alphaone', 3);
        $this->book($this->b, 'Dr Betaone', 3);
        $this->actingAs($this->admin());

        $all = $this->report();
        $this->assertStringContainsString('Dr Alphaone', $all);
        $this->assertStringContainsString('Dr Betaone', $all);

        $onlyA = $this->report(['hospital_id' => $this->a->id]);
        $this->assertStringContainsString('Dr Alphaone', $onlyA);
        $this->assertStringNotContainsString('Dr Betaone', $onlyA);
    }

    public function test_doctor_status_and_payment_filters(): void
    {
        $a1 = $this->book($this->a, 'Dr One', 3);
        $a2 = $this->book($this->a, 'Dr Two', 4);
        // Dr One's appointment is completed and paid; Dr Two's stays awaiting payment (payments are on).
        $a1->forceFill(['status' => AppointmentStatus::Completed, 'payment_status' => 'paid'])->save();
        $this->actingAs($this->admin());

        $byDoctor = $this->rows(['doctor_id' => $a1->doctor_id]);
        $this->assertStringContainsString('Dr One', $byDoctor);
        $this->assertStringNotContainsString('Dr Two', $byDoctor);

        $completed = $this->rows(['status' => 'completed']);
        $this->assertStringContainsString('Dr One', $completed);
        $this->assertStringNotContainsString('Dr Two', $completed);

        $paid = $this->rows(['payment_status' => 'paid']);
        $this->assertStringContainsString('Dr One', $paid);
        $this->assertStringNotContainsString('Dr Two', $paid);

        $pending = $this->rows(['payment_status' => 'pending']);
        $this->assertStringContainsString('Dr Two', $pending);
        $this->assertStringNotContainsString('Dr One', $pending);
    }

    public function test_the_date_range_filter(): void
    {
        $this->book($this->a, 'Dr Early', 3);   // 2026-11-05
        $this->book($this->a, 'Dr Late', 20);   // 2026-11-22
        $this->actingAs($this->admin());

        $early = $this->rows(['from' => '2026-11-01', 'to' => '2026-11-10']);
        $this->assertStringContainsString('Dr Early', $early);
        $this->assertStringNotContainsString('Dr Late', $early);
        $this->get('/admin/reports?from=2026-11-30&to=2026-11-01')->assertSessionHasErrors('to');
    }

    public function test_the_csv_export_honours_every_filter(): void
    {
        $this->book($this->a, 'Dr Alphaone', 3);
        $this->book($this->b, 'Dr Betaone', 3);
        $this->actingAs($this->admin());

        $csv = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&export=csv&hospital_id='.$this->b->id)->assertOk()->getContent();

        $this->assertStringContainsString('Dr Betaone', $csv);
        $this->assertStringNotContainsString('Dr Alphaone', $csv);
    }

    public function test_the_filter_form_offers_hospital_only_to_the_super_admin(): void
    {
        $this->book($this->a, 'Dr Alphaone', 3);
        $this->actingAs($this->admin());
        $this->assertStringContainsString('All hospitals', $this->report());

        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $this->a->id, 'admin_role_id' => \App\Models\AdminRole::where('key', 'hospital-admin')->value('id')])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($ha);
        $html = $this->report();
        $this->assertStringNotContainsString('All hospitals', $html);
        $this->assertStringContainsString('All doctors', $html);
        $this->assertStringContainsString('Any status', $html);
    }

    public function test_an_invalid_filter_is_a_validation_message_not_an_error_page(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/reports?status=nonsense')->assertSessionHasErrors('status');
        $this->get('/admin/reports?payment_status=nonsense')->assertSessionHasErrors('payment_status');
        $this->get('/admin/reports?doctor_id=abc')->assertSessionHasErrors('doctor_id');
        $this->get('/admin/reports?from=not-a-date')->assertSessionHasErrors('from');
    }

    public function test_reports_for_a_hospital_with_no_data_render_an_empty_state(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&hospital_id='.$this->b->id)->assertOk()->assertSee('No appointments in this period');
    }
}
