<?php

namespace Tests\Feature\Booking;

use App\Enums\ConsultationMode;
use App\Models\DoctorUnavailableDate;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\Slot;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityServiceTest extends TestCase
{
    use RefreshDatabase;

    private function slotsOn(int $daysAhead, $doctor)
    {
        return app(AvailabilityService::class)->slotsForDate($doctor, $this->slot($daysAhead, '00:00'));
    }

    public function test_grid_follows_working_hours_and_removes_the_break(): void
    {
        $doctor = $this->doctor(); // 09:00-17:00, break 13:00-14:00, 30 min
        $labels = $this->slotsOn(3, $doctor)->map(fn (Slot $s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'))->all();

        $this->assertContains('09:00', $labels);
        $this->assertContains('16:30', $labels);
        $this->assertNotContains('17:00', $labels);   // would end after closing time
        $this->assertNotContains('13:00', $labels);   // inside break
        $this->assertNotContains('13:30', $labels);
        $this->assertContains('14:00', $labels);
        $this->assertCount(14, $labels);              // 16 half-hours minus 2 for the break
    }

    public function test_buffer_widens_the_step_between_slots(): void
    {
        $doctor = $this->doctor(['duration_minutes' => 30, 'buffer_minutes' => 15]);
        $labels = $this->slotsOn(3, $doctor)->map(fn (Slot $s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'))->all();

        $this->assertSame(['09:00', '09:45', '10:30', '11:15', '12:00'], array_slice($labels, 0, 5));
    }

    public function test_past_slots_and_minimum_notice_are_not_bookable(): void
    {
        $doctor = $this->doctor();
        app(\App\Services\SettingsService::class)->update(['min_notice_minutes' => 60]);
        // "now" is 09:30 local on day 0 and min notice is 60 minutes -> earliest bookable is 10:30.
        $today = $this->slotsOn(0, $doctor)->keyBy(fn (Slot $s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'));

        $this->assertSame(Slot::UNAVAILABLE, $today['09:00']->state);
        $this->assertSame(Slot::UNAVAILABLE, $today['10:00']->state);
        $this->assertSame(Slot::AVAILABLE, $today['10:30']->state);
    }

    public function test_slots_beyond_the_advance_booking_window_are_not_bookable(): void
    {
        $doctor = $this->doctor();

        $this->assertTrue($this->slotsOn(5, $doctor)->contains->isAvailable());
        $this->assertFalse($this->slotsOn(45, $doctor)->contains->isAvailable());
    }

    public function test_doctor_leave_removes_slots(): void
    {
        $doctor = $this->doctor();
        DoctorUnavailableDate::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $this->slot(3, '00:00'),
            'ends_at' => $this->slot(3, '00:00')->addDay(),
            'reason' => 'Leave',
        ]);

        $this->assertCount(0, $this->slotsOn(3, $doctor));
        $this->assertGreaterThan(0, $this->slotsOn(4, $doctor)->count());
    }

    public function test_booked_slot_is_shown_as_booked_and_overlapping_neighbours_stay_free(): void
    {
        $doctor = $this->doctor();
        app(BookingService::class)->book($this->patient(), $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $slots = $this->slotsOn(3, $doctor)->keyBy(fn (Slot $s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'));

        $this->assertSame(Slot::BOOKED, $slots['10:00']->state);
        $this->assertSame(Slot::AVAILABLE, $slots['09:30']->state);
        $this->assertSame(Slot::AVAILABLE, $slots['10:30']->state);
    }

    public function test_available_dates_lists_only_days_with_free_slots(): void
    {
        $doctor = $this->doctor();
        DoctorUnavailableDate::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $this->slot(2, '00:00'),
            'ends_at' => $this->slot(2, '00:00')->addDay(),
        ]);

        $dates = collect(app(AvailabilityService::class)->availableDates($doctor, 5))->pluck('date');

        $this->assertNotContains($this->slot(2, '12:00')->setTimezone('Asia/Kolkata')->toDateString(), $dates->all());
        $this->assertContains($this->slot(3, '12:00')->setTimezone('Asia/Kolkata')->toDateString(), $dates->all());
    }
}
