<?php

namespace Tests\Feature\Web;

use App\Enums\ConsultationMode;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\Hospital;
use App\Models\Permission;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DoctorAccountService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A hospital admin must never see or change anything that belongs to another hospital. */
class HospitalIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $a;

    private Hospital $b;

    private User $adminA;

    private User $docA;

    private User $docB;

    private Appointment $apptA;

    private Appointment $apptB;

    private User $patientA;

    private User $patientB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);

        $this->a = Hospital::create(['name' => 'Alpha Hospital', 'slug' => 'alpha', 'status' => 'active', 'subscription_status' => 'active']);
        $this->b = Hospital::create(['name' => 'Beta Hospital', 'slug' => 'beta', 'status' => 'active', 'subscription_status' => 'active']);

        $this->adminA = $this->admin(false);
        $this->adminA->forceFill(['hospital_id' => $this->a->id])->save();
        $this->adminA->permissions()->sync(Permission::whereIn('key', array_keys(Permission::LEGACY))->pluck('id'));

        $this->docA = $this->doctor();
        $this->docA->forceFill(['hospital_id' => $this->a->id, 'name' => 'Dr Alpha'])->save();
        $this->docB = $this->doctor();
        $this->docB->forceFill(['hospital_id' => $this->b->id, 'name' => 'Dr Beta'])->save();

        $this->patientA = $this->patient(['name' => 'Patient OfAlpha']);
        $this->patientB = $this->patient(['name' => 'Patient OfBeta']);
        $this->apptA = app(BookingService::class)->book($this->patientA, $this->docA, $this->slot(3, '10:00'), ConsultationMode::Video);
        $this->apptB = app(BookingService::class)->book($this->patientB, $this->docB, $this->slot(3, '10:00'), ConsultationMode::Video);
    }

    public function test_appointments_inherit_the_doctors_hospital(): void
    {
        $this->assertSame($this->a->id, $this->apptA->hospital_id);
        $this->assertSame($this->b->id, $this->apptB->hospital_id);
    }

    public function test_a_hospital_admin_only_lists_their_own_hospitals_records(): void
    {
        $this->actingAs($this->adminA);

        $this->get('/admin/appointments')->assertOk()->assertSee($this->apptA->reference)->assertDontSee($this->apptB->reference);
        $this->get('/admin/doctors')->assertOk()->assertSee('Dr Alpha')->assertDontSee('Dr Beta');
        $this->get('/admin/patients')->assertOk()->assertSee('Patient OfAlpha')->assertDontSee('Patient OfBeta');
        $this->get('/admin/payments')->assertOk();
        $this->get('/admin')->assertOk()->assertSee('Patient OfAlpha')->assertDontSee('Patient OfBeta')->assertDontSee('Dr Beta');
    }

    public function test_records_of_another_hospital_are_not_found_by_id(): void
    {
        $this->actingAs($this->adminA);
        $b = $this->apptB->id;

        $this->get("/admin/appointments/{$b}")->assertNotFound();
        $this->post("/admin/appointments/{$b}/cancel", ['reason' => 'x'])->assertNotFound();
        $this->post("/admin/appointments/{$b}/status", ['status' => 'completed', 'reason' => 'x'])->assertNotFound();
        $this->post("/admin/appointments/{$b}/mark-paid")->assertNotFound();
        $this->get("/admin/doctors/{$this->docB->id}")->assertNotFound();
        $this->get("/admin/doctors/{$this->docB->id}/edit")->assertNotFound();
        $this->post("/admin/doctors/{$this->docB->id}/deactivate")->assertNotFound();
        $this->put("/admin/doctors/{$this->docB->id}/availability", [])->assertNotFound();
        $this->get("/admin/patients/{$this->patientB->id}")->assertNotFound();
        $this->post("/admin/patients/{$this->patientB->id}/deactivate")->assertNotFound();

        $this->assertSame('confirmed', $this->apptB->fresh()->status->value, 'nothing was changed');
        $this->assertTrue($this->docB->fresh()->isActive());
    }

    public function test_a_patient_who_booked_at_both_hospitals_is_visible_to_both(): void
    {
        app(BookingService::class)->book($this->patientA, $this->docB, $this->slot(4, '10:00'), ConsultationMode::Video);

        $this->actingAs($this->adminA)->get("/admin/patients/{$this->patientA->id}")->assertOk();
        $this->actingAs($this->adminA)->get('/admin/appointments')->assertDontSee($this->apptB->reference);
    }

    public function test_reports_are_pinned_to_the_admins_hospital_even_if_another_is_requested(): void
    {
        $this->actingAs($this->adminA);

        $html = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&hospital_id='.$this->b->id)->assertOk()->getContent();
        $this->assertStringContainsString('Dr Alpha', $html);
        $this->assertStringNotContainsString('Dr Beta', $html);

        $csv = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&export=csv&hospital_id='.$this->b->id)->assertOk()->getContent();
        $this->assertStringContainsString('Dr Alpha', $csv);
        $this->assertStringNotContainsString('Dr Beta', $csv);
    }

    public function test_the_super_admin_sees_everything_and_can_filter_by_hospital(): void
    {
        $super = $this->admin();
        $this->actingAs($super);

        $this->get('/admin/appointments')->assertSee($this->apptA->reference)->assertSee($this->apptB->reference);
        $all = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30')->getContent();
        $this->assertStringContainsString('Dr Alpha', $all);
        $this->assertStringContainsString('Dr Beta', $all);
        $onlyB = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&hospital_id='.$this->b->id)->getContent();
        $this->assertStringNotContainsString('Dr Alpha', $onlyB);
        $this->assertStringContainsString('Dr Beta', $onlyB);
    }

    public function test_a_hospital_admin_creates_doctors_only_in_their_own_hospital(): void
    {
        $this->actingAs($this->adminA);

        $this->post('/admin/doctors', [
            'name' => 'Dr New', 'email' => 'new@example.com', 'specialty_id' => $this->docA->doctorProfile->specialty_id,
            'qualifications' => 'MBBS', 'experience_years' => 1, 'consultation_fee' => 300, 'duration_minutes' => 30, 'buffer_minutes' => 0,
            'consultation_modes' => ['video'], 'approval_status' => 'approved',
            'hospital_id' => $this->b->id, // an attempt to plant a doctor in someone else's hospital
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->a->id, User::where('email', 'new@example.com')->value('hospital_id'));
    }

    public function test_platform_only_areas_are_closed_to_hospital_admins(): void
    {
        $this->actingAs($this->adminA);

        $this->get('/admin/settings')->assertForbidden();
        $this->put('/admin/settings', [])->assertForbidden();
        $this->get('/admin/specialties/create')->assertForbidden();
        $this->post('/admin/specialties', ['name' => 'X'])->assertForbidden();
    }

    public function test_the_admin_list_hides_other_hospitals_and_platform_admins(): void
    {
        $other = $this->admin(false);
        $other->forceFill(['hospital_id' => $this->b->id, 'name' => 'Beta Admin'])->save();
        $super = $this->admin();
        $super->forceFill(['name' => 'Platform Boss'])->save();

        $this->actingAs($this->adminA)->get('/admin/admins')->assertOk()->assertDontSee('Beta Admin')->assertDontSee('Platform Boss');
    }

    public function test_the_mobile_admin_api_is_scoped_too(): void
    {
        Sanctum::actingAs($this->adminA);

        $refs = collect($this->getJson('/api/v1/admin/appointments')->assertOk()->json('data'))->pluck('reference');
        $this->assertTrue($refs->contains($this->apptA->reference));
        $this->assertFalse($refs->contains($this->apptB->reference));
        $this->assertSame(1, $this->getJson('/api/v1/admin/dashboard')->json('stats.total'));
    }

    public function test_view_only_admins_cannot_create_or_update(): void
    {
        $viewer = $this->admin(false);
        $viewer->forceFill(['hospital_id' => $this->a->id])->save();
        $viewer->permissions()->sync(Permission::whereIn('key', ['doctors.view', 'appointments.view'])->pluck('id'));
        $this->actingAs($viewer);

        $this->get('/admin/doctors')->assertOk();
        $this->get("/admin/doctors/{$this->docA->id}")->assertOk();
        $this->get('/admin/doctors/create')->assertForbidden();
        $this->post('/admin/doctors', [])->assertForbidden();
        $this->post("/admin/doctors/{$this->docA->id}/deactivate")->assertForbidden();
        $this->post("/admin/appointments/{$this->apptA->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->get('/admin/patients')->assertForbidden();
        $this->get('/admin/reports')->assertForbidden();
    }

    public function test_a_role_grants_its_permissions_and_the_menu_follows_the_backend(): void
    {
        $role = \App\Models\AdminRole::create(['key' => 'front-desk', 'name' => 'Front desk']);
        $role->permissions()->sync(Permission::whereIn('key', ['patients.view', 'patients.create'])->pluck('id'));
        $clerk = $this->admin(false);
        $clerk->forceFill(['hospital_id' => $this->a->id, 'admin_role_id' => $role->id])->save();

        $this->actingAs($clerk);
        $this->get('/admin/patients')->assertOk();
        $this->get('/admin/patients/create')->assertOk();
        $this->get('/admin/doctors')->assertForbidden();
        $this->assertContains('patients.create', $clerk->fresh()->permissionKeys());
    }

    public function test_an_admin_without_a_hospital_is_confined_to_nothing_not_everything(): void
    {
        $orphan = $this->admin(false);
        $orphan->forceFill(['hospital_id' => null])->save();
        $orphan->permissions()->sync(Permission::whereIn('key', array_keys(Permission::LEGACY))->pluck('id'));

        $this->actingAs($orphan)->get('/admin/appointments')->assertOk()->assertDontSee($this->apptA->reference)->assertDontSee($this->apptB->reference);
        $this->get("/admin/appointments/{$this->apptA->id}")->assertNotFound();
    }

    public function test_an_inactive_hospital_takes_no_bookings_and_its_doctors_leave_the_directory(): void
    {
        $this->b->update(['status' => 'inactive']);

        $this->getJson('/api/v1/doctors')->assertOk()->assertJsonMissing(['name' => 'Dr Beta'])->assertJsonFragment(['name' => 'Dr Alpha']);
        $this->getJson('/api/v1/hospitals')->assertOk()->assertJsonFragment(['name' => 'Alpha Hospital'])->assertJsonMissing(['name' => 'Beta Hospital']);

        $this->expectException(BookingRuleException::class);
        app(BookingService::class)->book($this->patientA, $this->docB, $this->slot(5, '10:00'), ConsultationMode::Video);
    }

    public function test_patients_can_filter_doctors_by_hospital(): void
    {
        $res = $this->getJson('/api/v1/doctors?hospital_id='.$this->a->id)->assertOk();
        $names = collect($res->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Dr Alpha'));
        $this->assertFalse($names->contains('Dr Beta'));
        $this->assertSame('Alpha Hospital', $res->json('data.0.hospital.name'));
    }

    public function test_the_plan_limits_how_many_doctors_a_hospital_can_have(): void
    {
        $plan = SubscriptionPlan::create(['name' => 'Starter', 'slug' => 'starter', 'max_doctors' => 1]);
        $this->a->update(['subscription_plan_id' => $plan->id]); // Alpha already has one doctor

        $this->expectException(BookingRuleException::class);
        app(DoctorAccountService::class)->create([
            'name' => 'Dr Two', 'email' => 'two@example.com', 'specialty_id' => $this->docA->doctorProfile->specialty_id,
            'qualifications' => 'MBBS', 'experience_years' => 1, 'consultation_fee' => 100, 'duration_minutes' => 30,
            'buffer_minutes' => 0, 'consultation_modes' => ['video'], 'approval_status' => 'approved',
        ], $this->adminA);
    }
}
