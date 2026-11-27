<?php

namespace Tests\Feature\Api;

use App\Enums\ConsultationMode;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoctorAvailabilityApiTest extends TestCase
{
    use RefreshDatabase;

    private function hours(array $rows): array
    {
        return array_map(fn ($r) => ['weekday' => $r[0], 'start_time' => $r[1], 'end_time' => $r[2]], $rows);
    }

    public function test_doctor_reads_their_schedule(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($doctor);

        $res = $this->getJson('/api/v1/doctor/availability')->assertOk()
            ->assertJsonPath('data.can_manage', true)->assertJsonPath('data.timezone', 'Asia/Kolkata')->assertJsonPath('data.duration_minutes', 30);

        $this->assertCount(7, $res->json('data.hours'));
        $this->assertCount(7, $res->json('data.breaks'));
        $this->assertSame(['weekday' => 0, 'start_time' => '09:00', 'end_time' => '17:00'], $res->json('data.hours.0'));
    }

    public function test_doctor_replaces_weekly_hours_and_patients_see_the_change_immediately(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($doctor);
        $date = $this->slot(3, '00:00')->setTimezone('Asia/Kolkata'); // Thursday
        $weekday = $date->dayOfWeek;

        $this->putJson('/api/v1/doctor/availability', [
            'hours' => $this->hours([[$weekday, '10:00', '12:00']]),
            'breaks' => [],
        ])->assertOk()->assertJsonCount(1, 'data.hours');

        $slots = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date->toDateString()}")->json('data');
        $this->assertSame(['10:00', '10:30', '11:00', '11:30'], array_column($slots, 'start_local'));

        $next = $date->addDay()->toDateString(); // not a working day any more
        $this->assertSame([], $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$next}")->json('data'));
    }

    public function test_invalid_schedules_are_rejected(): void
    {
        Sanctum::actingAs($this->doctor());

        $this->putJson('/api/v1/doctor/availability', ['hours' => $this->hours([[1, '17:00', '09:00']])])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_hours');

        $this->putJson('/api/v1/doctor/availability', ['hours' => $this->hours([[1, '09:00', '12:00'], [1, '11:00', '14:00']])])
            ->assertStatus(422)->assertJsonPath('error.code', 'overlapping_hours');

        $this->putJson('/api/v1/doctor/availability', [
            'hours' => $this->hours([[1, '09:00', '12:00']]),
            'breaks' => $this->hours([[1, '13:00', '14:00']]),
        ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_break');

        $this->putJson('/api/v1/doctor/availability', ['hours' => [['weekday' => 9, 'start_time' => 'x', 'end_time' => '10:00']]])
            ->assertJsonValidationErrors(['hours.0.weekday', 'hours.0.start_time']);

        $this->putJson('/api/v1/doctor/availability', [])->assertJsonValidationErrors('hours');
    }

    public function test_a_failed_update_leaves_the_existing_schedule_intact(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($doctor);
        $before = DoctorAvailability::where('doctor_id', $doctor->id)->count();

        $this->putJson('/api/v1/doctor/availability', ['hours' => $this->hours([[1, '09:00', '12:00'], [1, '11:00', '14:00']])])->assertStatus(422);

        $this->assertSame($before, DoctorAvailability::where('doctor_id', $doctor->id)->count());
    }

    public function test_doctor_without_the_permission_cannot_change_availability(): void
    {
        $doctor = $this->doctor(['can_manage_availability' => false]);
        Sanctum::actingAs($doctor);

        $this->getJson('/api/v1/doctor/availability')->assertOk()->assertJsonPath('data.can_manage', false);
        $this->putJson('/api/v1/doctor/availability', ['hours' => $this->hours([[1, '09:00', '12:00']])])->assertForbidden();
        $this->postJson('/api/v1/doctor/unavailable-dates', ['from_date' => '2026-11-10', 'to_date' => '2026-11-11'])->assertForbidden();
        $this->assertSame(14, DoctorAvailability::where('doctor_id', $doctor->id)->count());
    }

    public function test_time_off_blocks_slots_and_can_be_removed(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($doctor);
        $date = $this->slot(5, '00:00')->setTimezone('Asia/Kolkata')->toDateString();

        $id = $this->postJson('/api/v1/doctor/unavailable-dates', ['from_date' => $date, 'to_date' => $date, 'reason' => 'Conference'])
            ->assertCreated()->json('data.id');

        $this->assertSame([], $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date}")->json('data'));
        $this->getJson('/api/v1/doctor/availability')->assertJsonCount(1, 'data.time_off');

        $this->deleteJson("/api/v1/doctor/unavailable-dates/{$id}")->assertOk();
        $this->assertNotEmpty($this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date}")->json('data'));
    }

    public function test_time_off_is_refused_while_upcoming_appointments_exist_in_the_range(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        Sanctum::actingAs($doctor);
        $date = $this->slot(3, '00:00')->setTimezone('Asia/Kolkata')->toDateString();

        $this->postJson('/api/v1/doctor/unavailable-dates', ['from_date' => $date, 'to_date' => $date])
            ->assertStatus(422)->assertJsonPath('error.code', 'appointments_in_range');
        $this->assertSame(0, DoctorUnavailableDate::count());

        // After cancelling, the doctor may block the day.
        app(BookingService::class)->cancel($a, $doctor, 'Unavailable');
        $this->postJson('/api/v1/doctor/unavailable-dates', ['from_date' => $date, 'to_date' => $date])->assertCreated();
    }

    public function test_doctor_cannot_delete_another_doctors_time_off(): void
    {
        $other = $this->doctor();
        $entry = DoctorUnavailableDate::create(['doctor_id' => $other->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
        Sanctum::actingAs($this->doctor());

        $this->deleteJson("/api/v1/doctor/unavailable-dates/{$entry->id}")->assertNotFound();
        $this->assertSame(1, DoctorUnavailableDate::count());
    }
}
