<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DoctorAvailabilityService;
use App\Services\SettingsService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The availability engine, driven through the same HTTP endpoints Flutter calls. Nothing here is a hard-coded slot list:
 * every expectation is derived from the doctor's SAVED windows / breaks / duration and the real appointment rows.
 *
 * "Now" in these tests is Monday 2 Nov 2026 09:30 IST (see TestCase). Saturday 14 Nov 2026 (weekday 6) is the working day.
 */
class AvailabilityEngineTest extends TestCase
{
    use RefreshDatabase;

    private const SAT = '2026-11-14';

    private const SUN = '2026-11-15';

    private function doc(int $duration = 30, int $buffer = 0): User
    {
        return $this->doctor(['duration_minutes' => $duration, 'buffer_minutes' => $buffer], withHours: false);
    }

    /** Saves a schedule through the real service (validation included). */
    private function schedule(User $doctor, array $windows, array $breaks = []): void
    {
        $row = fn (array $r) => ['weekday' => $r[0], 'start_time' => $r[1], 'end_time' => $r[2]];
        app(DoctorAvailabilityService::class)->replaceWeekly($doctor, array_map($row, $windows), array_map($row, $breaks), acknowledgeConflicts: true);
    }

    /** What Flutter receives: the start times (platform timezone, HH:MM) of the slots the API offers for a day. */
    private function offered(User $doctor, string $date): array
    {
        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date}")->assertOk();

        return collect($r->json('data'))->pluck('start_local')->all();
    }

    private function book(User $patient, User $doctor, string $date, string $hm): Appointment
    {
        $start = CarbonImmutable::parse("$date $hm", 'Asia/Kolkata')->utc();

        return app(BookingService::class)->book($patient, $doctor, $start, ConsultationMode::Video);
    }

    // --- 1. multiple working windows ------------------------------------------------------------------

    public function test_a_single_window_offers_every_30_minute_start_that_fits(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);

        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], $this->offered($doctor, self::SAT));
    }

    public function test_each_window_is_processed_independently_and_a_short_window_offers_nothing(): void
    {
        // The brief's Saturday: 07:00-08:00 and 20:34-21:00 (only 26 minutes).
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '07:00', '08:00'], [6, '20:34', '21:00']]);

        $this->assertSame(['07:00', '07:30'], $this->offered($doctor, self::SAT));
    }

    public function test_a_window_exactly_as_long_as_the_consultation_offers_one_slot_and_one_minute_less_offers_none(): void
    {
        $doctor = $this->doc(26);
        $this->schedule($doctor, [[6, '20:34', '21:00']]);
        $this->assertSame(['20:34'], $this->offered($doctor, self::SAT), '26 minutes fits a 26-minute consultation exactly');

        $thirty = $this->doc(30);
        $this->schedule($thirty, [[6, '20:34', '21:00']]);
        $this->assertSame([], $this->offered($thirty, self::SAT), 'a 26-minute window cannot hold 30 minutes');
    }

    public function test_adjacent_windows_are_never_merged_into_one_appointment(): void
    {
        $doctor = $this->doc();
        // 07:00-07:45 and 07:45-08:30: a merged view would allow 07:30-08:00; independent windows must not.
        $this->schedule($doctor, [[6, '07:00', '07:45'], [6, '07:45', '08:30']]);

        $this->assertSame(['07:00', '07:45'], $this->offered($doctor, self::SAT));
    }

    public function test_many_windows_in_a_day_are_supported(): void
    {
        $doctor = $this->doc();
        $windows = [];
        foreach (range(0, 7) as $i) {
            $windows[] = [6, sprintf('%02d:00', 8 + $i * 2), sprintf('%02d:30', 8 + $i * 2)];
        }
        $this->schedule($doctor, $windows);

        $this->assertSame(['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00', '22:00'], $this->offered($doctor, self::SAT));
    }

    public function test_overlapping_windows_are_refused_with_a_clear_error(): void
    {
        $doctor = $this->doc();
        $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => [
            ['weekday' => 6, 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => 6, 'start_time' => '11:00', 'end_time' => '14:00'],
        ]])->assertStatus(422)->assertJsonPath('error.code', 'overlapping_hours');
    }

    public function test_the_api_warns_when_a_window_is_shorter_than_the_consultation(): void
    {
        $doctor = $this->doc();

        $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => [
            ['weekday' => 6, 'start_time' => '07:00', 'end_time' => '08:00'],
            ['weekday' => 6, 'start_time' => '20:34', 'end_time' => '21:00'],
        ]])->assertOk()->assertJsonPath('meta.warnings.0', 'Saturday 20:34–21:00 is shorter than the 30-minute consultation, so it offers no slots.');
    }

    // --- 2. breaks ----------------------------------------------------------------------------------

    public function test_a_lunch_break_removes_exactly_the_overlapping_slots(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '17:00']], [[6, '13:00', '14:00']]);

        $slots = $this->offered($doctor, self::SAT);

        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30'], $slots);
    }

    public function test_multiple_breaks_and_their_boundaries(): void
    {
        $doctor = $this->doc();
        // Breaks 10:15-10:45 (cuts into two slots) and 13:00-14:00 (aligned with the grid).
        $this->schedule($doctor, [[6, '09:00', '15:00']], [[6, '10:15', '10:45'], [6, '13:00', '14:00']]);

        $slots = $this->offered($doctor, self::SAT);

        $this->assertNotContains('10:00', $slots, '10:00-10:30 overlaps the break start');
        $this->assertNotContains('10:30', $slots, '10:30-11:00 overlaps the break end');
        $this->assertContains('09:30', $slots, '09:30-10:00 ends before the break starts');
        $this->assertContains('11:00', $slots, 'starts exactly when the first break ends');
        $this->assertContains('12:30', $slots, '12:30-13:00 ends exactly when the second break starts: allowed');
        $this->assertNotContains('13:00', $slots);
        $this->assertNotContains('13:30', $slots);
        $this->assertContains('14:00', $slots, 'starts exactly when the second break ends: allowed');
        $this->assertSame('14:30', end($slots), '15:00 would end after the window');
    }

    public function test_a_window_end_that_is_not_on_the_grid_drops_the_last_partial_slot(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '10:45']]);

        // 10:00-10:30 still fits inside 10:45; 10:30-11:00 would end after the window, so it is not offered.
        $this->assertSame(['09:00', '09:30', '10:00'], $this->offered($doctor, self::SAT));
    }

    public function test_a_break_outside_working_hours_is_refused(): void
    {
        $doctor = $this->doc();
        $this->expectExceptionMessage('Each break must fall inside');
        $this->schedule($doctor, [[6, '09:00', '12:00']], [[6, '13:00', '14:00']]);
    }

    // --- 3. existing appointments / overlap ----------------------------------------------------------

    public function test_a_booked_slot_is_not_offered_to_anyone_and_cancelling_frees_it(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, self::SAT, '10:00');

        $this->assertSame(['09:00', '09:30', '10:30', '11:00', '11:30'], $this->offered($doctor, self::SAT));
        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SAT);
        $this->assertTrue(collect($r->json('data'))->every(fn ($s) => $s['available'] === true && $s['state'] === 'available'), 'only bookable slots are sent');
        $this->assertStringNotContainsString('booked', $r->getContent(), 'no trace of another patient\'s booking');

        app(BookingService::class)->cancel($a, $patient);

        $this->assertContains('10:00', $this->offered($doctor, self::SAT));
    }

    public function test_overlap_is_interval_based_not_start_time_equality(): void
    {
        // A 45-minute appointment 09:45-10:30 is booked; the doctor then switches to 30-minute sessions (grid 09:00, 09:30, 10:00 ...).
        $doctor = $this->doc(45);
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $this->book($this->patient(), $doctor, self::SAT, '09:45');
        $doctor->doctorProfile->update(['duration_minutes' => 30]);

        $slots = $this->offered($doctor, self::SAT);

        $this->assertNotContains('09:30', $slots, '09:30-10:00 ends inside the existing 09:45-10:30 appointment (a partial overlap)');
        $this->assertNotContains('10:00', $slots, '10:00-10:30 starts inside it');
        $this->assertContains('09:00', $slots, '09:00-09:30 ends before it starts');
        $this->assertContains('10:30', $slots, '10:30-11:00 starts exactly when it ends');
    }

    public function test_in_progress_and_completed_appointments_block_their_slots_but_cancelled_ones_do_not(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $inProgress = $this->book($this->patient(), $doctor, self::SAT, '09:00');
        $done = $this->book($this->patient(), $doctor, self::SAT, '09:30');
        $cancelled = $this->book($this->patient(), $doctor, self::SAT, '10:00');
        $inProgress->forceFill(['status' => AppointmentStatus::InProgress])->save();
        $done->forceFill(['status' => AppointmentStatus::Completed])->save();
        app(BookingService::class)->cancel($cancelled, $cancelled->patient);

        $this->assertSame(['10:00', '10:30', '11:00', '11:30'], $this->offered($doctor, self::SAT));
    }

    public function test_the_buffer_after_an_appointment_is_kept_free(): void
    {
        $doctor = $this->doc(30, 15); // 45-minute grid: 09:00, 09:45, 10:30 ...
        $this->schedule($doctor, [[6, '09:00', '12:00']]);

        $this->assertSame(['09:00', '09:45', '10:30', '11:15'], $this->offered($doctor, self::SAT));
        $this->book($this->patient(), $doctor, self::SAT, '09:45');
        $this->assertSame(['09:00', '10:30', '11:15'], $this->offered($doctor, self::SAT));
    }

    // --- simultaneous bookings --------------------------------------------------------------------------

    public function test_two_patients_cannot_hold_the_same_slot(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $first = $this->patient();
        $second = $this->patient();
        $start = CarbonImmutable::parse(self::SAT.' 10:00', 'Asia/Kolkata')->utc();

        $this->actingAs($first, 'sanctum')->postJson('/api/v1/appointments', ['doctor_id' => $doctor->id, 'starts_at' => $start->toIso8601String(), 'mode' => 'video'])->assertCreated();
        $this->actingAs($second, 'sanctum')->postJson('/api/v1/appointments', ['doctor_id' => $doctor->id, 'starts_at' => $start->toIso8601String(), 'mode' => 'video'])
            ->assertStatus(409);

        $this->assertSame(1, Appointment::where('doctor_id', $doctor->id)->count());
    }

    public function test_the_database_itself_refuses_a_duplicate_slot(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $a = $this->book($this->patient(), $doctor, self::SAT, '10:00');

        $clone = $a->replicate(['reference', 'idempotency_key'])->forceFill(['reference' => 'DA-CLONE001', 'patient_id' => $this->patient()->id]);
        $this->expectException(QueryException::class); // the unique slot_lock column
        $clone->save();
    }

    public function test_a_stale_slot_is_revalidated_at_confirmation(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $start = CarbonImmutable::parse(self::SAT.' 10:00', 'Asia/Kolkata')->utc();

        // The patient has the slot on screen; meanwhile the doctor moves their hours and someone else books.
        $this->schedule($doctor, [[6, '11:00', '12:00']]);

        $this->expectException(SlotUnavailableException::class);
        app(BookingService::class)->book($this->patient(), $doctor, $start, ConsultationMode::Video);
    }

    // --- 4. doctor modifies availability --------------------------------------------------------------

    public function test_a_schedule_change_that_strands_a_booking_is_refused_until_acknowledged(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, self::SAT, '10:00');
        $new = [['weekday' => 6, 'start_time' => '11:00', 'end_time' => '12:00']];

        $r = $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => $new, 'breaks' => []])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'schedule_conflicts')
            ->assertJsonPath('error.details.conflicts.0.id', $a->id)
            ->assertJsonPath('error.details.conflicts.0.starts_at_local', self::SAT.' 10:00');
        $this->assertStringContainsString('Cancel or resolve them first', $r->json('message'));

        // Nothing changed: schedule, booking and history are intact.
        $this->assertSame(['09:00', '09:30', '10:30', '11:00', '11:30'], $this->offered($doctor, self::SAT));
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);

        // Resolution: the doctor confirms the booking stays.
        $this->putJson('/api/v1/doctor/availability', ['hours' => $new, 'breaks' => [], 'acknowledge_conflicts' => true])
            ->assertOk()->assertJsonPath('meta.affected_appointments', 1);
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status, 'never auto-cancelled');
        $this->assertSame(['11:00', '11:30'], $this->offered($doctor, self::SAT), 'the stranded slot is not offered to anyone else');
        $this->assertSame(1, $a->events()->count(), 'appointment history preserved');
    }

    public function test_cancelling_the_conflicting_booking_is_the_other_resolution(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $a = $this->book($patient = $this->patient(), $doctor, self::SAT, '10:00');
        $new = [['weekday' => 6, 'start_time' => '11:00', 'end_time' => '12:00']];

        app(BookingService::class)->cancel($a, $patient);

        $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => $new, 'breaks' => []])->assertOk();
        $this->assertSame(AppointmentStatus::Cancelled, $a->fresh()->status);
        $this->assertSame(['11:00', '11:30'], $this->offered($doctor, self::SAT));
    }

    public function test_a_schedule_change_with_no_conflict_needs_no_acknowledgement(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '12:00']]);
        $this->book($this->patient(), $doctor, self::SAT, '10:00');

        // Extending the hours does not strand anything.
        $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => [['weekday' => 6, 'start_time' => '08:00', 'end_time' => '13:00']], 'breaks' => []])
            ->assertOk()->assertJsonPath('meta.affected_appointments', 0);
    }

    // --- 5. dates and slots always reflect the latest saved availability -------------------------------

    public function test_dates_and_slots_follow_the_latest_saved_schedule_and_are_never_cacheable(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '10:00']]);

        $dates = $this->getJson("/api/v1/doctors/{$doctor->id}/dates")->assertOk();
        $this->assertStringContainsString('no-store', (string) $dates->headers->get('Cache-Control'));
        $this->assertContains(self::SAT, collect($dates->json('data'))->pluck('date')->all());
        $this->assertNotContains(self::SUN, collect($dates->json('data'))->pluck('date')->all());
        $slots = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SAT);
        $this->assertStringContainsString('no-store', (string) $slots->headers->get('Cache-Control'));

        $this->schedule($doctor, [[0, '09:00', '10:00']]); // Sunday only now

        $dates = collect($this->getJson("/api/v1/doctors/{$doctor->id}/dates")->json('data'))->pluck('date')->all();
        $this->assertNotContains(self::SAT, $dates);
        $this->assertContains(self::SUN, $dates);
        $this->assertSame([], $this->offered($doctor, self::SAT));
        $this->assertSame(['09:00', '09:30'], $this->offered($doctor, self::SUN), 'a different date returns that date\'s slots');
    }

    public function test_a_disabled_day_offers_nothing(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[1, '09:00', '12:00'], [3, '09:00', '12:00']]); // Mon, Wed only

        $this->assertSame([], $this->offered($doctor, '2026-11-10'), 'Tuesday is off');
        $this->assertNotSame([], $this->offered($doctor, '2026-11-11'), 'Wednesday is on');
    }

    // --- 6. duration ---------------------------------------------------------------------------------

    public function test_slot_booking_and_end_time_all_use_the_configured_duration(): void
    {
        $doctor = $this->doc(45);
        $this->schedule($doctor, [[6, '09:00', '11:15']]);

        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SAT)->assertOk();
        $this->assertSame(45, $r->json('meta.duration_minutes'));
        $this->assertSame(['09:00', '09:45', '10:30'], collect($r->json('data'))->pluck('start_local')->all());
        $this->assertSame(['09:45', '10:30', '11:15'], collect($r->json('data'))->pluck('end_local')->all());

        $a = $this->book($this->patient(), $doctor, self::SAT, '09:45');

        $this->assertSame(45, $a->duration_minutes);
        $this->assertSame('10:30', $a->endsAtLocal()->format('H:i'));
        $this->assertSame(45, (int) abs($a->starts_at->diffInMinutes($a->ends_at)));
    }

    public function test_an_appointment_can_never_extend_past_its_working_window(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '09:00', '10:45']]);

        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor, self::SAT, '10:30'); // would run to 11:00
    }

    // --- 7. timezone, past, midnight ---------------------------------------------------------------------

    public function test_past_and_too_soon_slots_are_filtered_using_the_server_clock(): void
    {
        $doctor = $this->doc();
        app(SettingsService::class)->update(['min_notice_minutes' => 60]);
        $this->schedule($doctor, [[1, '07:00', '12:00']]); // Mondays; "now" is Monday 09:30 IST, minimum notice 60 min

        $this->assertSame(['10:30', '11:00', '11:30'], $this->offered($doctor, '2026-11-02'));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-02 11:00', 'Asia/Kolkata'));
        $this->assertSame([], $this->offered($doctor, '2026-11-02'), 'nothing left today');

        $this->assertSame(['07:00', '07:30', '08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], $this->offered($doctor, '2026-11-09'), 'next Monday is untouched');
    }

    /** The client's reported case: window 9-10 PM, it is 8:34 PM. Both 9:00 and 9:30 must be offered (platform setting: no minimum notice). */
    public function test_a_9_to_10_pm_window_offers_both_slots_at_8_34_pm(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '21:00', '22:00']]);
        app(SettingsService::class)->update(['min_notice_minutes' => 0]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse(self::SAT.' 20:34', 'Asia/Kolkata'));

        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SAT)->assertOk();

        $this->assertSame(['21:00', '21:30'], $r->json('data.*.start_local'));
        $this->assertSame(['9:00 PM', '9:30 PM'], $r->json('data.*.label'));
        $this->assertSame('2026-11-14T16:30:00+00:00', $r->json('data.1.ends_at'), 'the last slot ends 10:00 PM IST');

        // Once 9:00 PM has started, that slot disappears and the later one remains.
        CarbonImmutable::setTestNow(CarbonImmutable::parse(self::SAT.' 21:05', 'Asia/Kolkata'));
        $this->assertSame(['21:30'], $this->offered($doctor, self::SAT));
    }

    /** Platform default (nothing saved): at 7:40 AM today's 8:00 AM slot is the first one offered, and today is a bookable date. */
    public function test_by_default_the_next_slot_after_now_is_bookable_today(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '07:00', '12:00']]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse(self::SAT.' 07:40', 'Asia/Kolkata'));

        $this->assertSame(0, app(SettingsService::class)->int('min_notice_minutes'));
        $this->assertSame(['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], $this->offered($doctor, self::SAT));

        $dates = $this->getJson("/api/v1/doctors/{$doctor->id}/dates")->assertOk()->json('data.*.date');
        $this->assertSame(self::SAT, $dates[0], 'today is the first bookable date');
    }

    /** Documents the other side: with the 60-minute notice default, the same window is hidden at 8:34 PM. */
    public function test_a_minimum_notice_setting_hides_slots_that_start_too_soon(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '21:00', '22:00']]);
        app(SettingsService::class)->update(['min_notice_minutes' => 60]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse(self::SAT.' 20:34', 'Asia/Kolkata'));

        $this->assertSame([], $this->offered($doctor, self::SAT));
    }

    public function test_slots_follow_ist_with_correct_utc_instants(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '22:00', '23:00']]);

        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SAT)->assertOk();

        $this->assertSame('Asia/Kolkata', $r->json('meta.timezone'));
        $this->assertSame('22:00', $r->json('data.0.start_local'));
        $this->assertSame('10:00 PM', $r->json('data.0.label'));
        $this->assertSame('2026-11-14T16:30:00+00:00', $r->json('data.0.starts_at'), '22:00 IST is 16:30 UTC');
        $this->assertSame('2026-11-14T17:00:00+00:00', $r->json('data.0.ends_at'));
        $this->assertSame('2026-11-14T17:30:00+00:00', $r->json('data.1.ends_at'));
    }

    public function test_the_midnight_boundary_belongs_to_the_right_ist_day(): void
    {
        $doctor = $this->doc();
        // Saturday runs to midnight; Sunday starts at midnight.
        $this->schedule($doctor, [[6, '22:00', '24:00'], [0, '00:00', '01:00']]);

        $this->assertSame(['22:00', '22:30', '23:00', '23:30'], $this->offered($doctor, self::SAT), 'the last slot is 23:30-00:00');
        $this->assertSame(['00:00', '00:30'], $this->offered($doctor, self::SUN));

        $late = $this->book($this->patient(), $doctor, self::SAT, '23:30');
        $this->assertSame(self::SUN.' 00:00', $late->endsAtLocal()->format('Y-m-d H:i'), 'ends exactly at midnight, on Sunday');

        // Booking the last slot of Saturday does not touch Sunday's first slot, and vice versa.
        $this->assertSame(['22:00', '22:30', '23:00'], $this->offered($doctor, self::SAT));
        $this->assertSame(['00:00', '00:30'], $this->offered($doctor, self::SUN));

        // 00:00 IST on Sunday is 18:30 UTC on Saturday: the day is decided in IST, not UTC.
        $r = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=".self::SUN);
        $this->assertSame('2026-11-14T18:30:00+00:00', $r->json('data.0.starts_at'));
        $this->assertSame('00:00', $r->json('data.0.start_local'));
    }

    // --- 8. consultation room timing ----------------------------------------------------------------------

    public function test_the_room_opens_10_minutes_before_and_closes_30_minutes_after_the_booked_end(): void
    {
        // The reference appointment: 10:00 PM - 10:30 PM.
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '08:00', '23:30']]);
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, self::SAT, '22:00');
        config(['doctorapp.video.agora.app_id' => 'app-id-123', 'doctorapp.video.agora.app_certificate' => 'cert-456']);
        $at = fn (string $hm) => CarbonImmutable::setTestNow(CarbonImmutable::parse(self::SAT." $hm", 'Asia/Kolkata'));

        $r = $this->actingAs($patient, 'sanctum')->getJson("/api/v1/appointments/{$a->id}")->assertOk();
        $this->assertSame('2026-11-14T16:20:00+00:00', $r->json('data.join.opens_at'), '9:50 PM IST');
        $this->assertSame('2026-11-14T17:30:00+00:00', $r->json('data.join.closes_at'), '11:00 PM IST');

        $check = fn (string $hm) => $this->getJson("/api/v1/appointments/{$a->id}/join-status")->assertOk()->json('data.can_join');
        $at('21:49');
        $this->assertFalse($check('21:49'));
        $at('21:50');
        $this->assertTrue($check('21:50'));
        $at('22:15');
        $this->assertTrue($check('22:15'), 'during the appointment');
        $at('22:45');
        $this->assertTrue($check('22:45'), 'inside the post-appointment grace');
        $at('23:00');
        $this->assertTrue($check('23:00'));
        $at('23:01');
        $this->assertFalse($check('23:01'));
        $this->postJson("/api/v1/appointments/{$a->id}/join-token")->assertForbidden()->assertJsonPath('error.code', 'cannot_join');
    }

    public function test_the_grace_period_is_configurable(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '08:00', '23:30']]);
        $a = $this->book($this->patient(), $doctor, self::SAT, '22:00');
        app(SettingsService::class)->update(['join_grace_minutes' => 45]);

        $w = app(VideoService::class)->joinWindow($a->fresh());

        $this->assertSame('23:15', $w['closes_at']->setTimezone('Asia/Kolkata')->format('H:i'));
    }

    public function test_the_room_grace_never_blocks_or_frees_the_calendar(): void
    {
        $doctor = $this->doc();
        $this->schedule($doctor, [[6, '08:00', '23:30']]);
        $first = $this->book($this->patient(), $doctor, self::SAT, '22:00');

        // 22:30 and 23:00 are inside the first appointment's room grace (open until 23:00), yet they stay bookable.
        $slots = $this->offered($doctor, self::SAT);
        $this->assertContains('22:30', $slots);
        $this->assertContains('23:00', $slots);
        $this->assertNotContains('22:00', $slots);

        $second = $this->book($this->patient(), $doctor, self::SAT, '22:30');
        $this->assertSame(AppointmentStatus::Confirmed, $second->status, 'back-to-back appointments are allowed');
        $this->assertTrue($first->fresh()->ends_at->equalTo($second->starts_at));
    }
}
