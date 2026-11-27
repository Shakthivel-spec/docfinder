<?php

namespace Tests\Feature\Api;

use App\Models\DoctorUnavailableDate;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_is_public_and_exposes_booking_rules_without_secrets(): void
    {
        config(['doctorapp.video.agora.app_certificate' => 'super-secret-cert']);

        $res = $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Kolkata')
            ->assertJsonPath('data.payments_enabled', false)
            ->assertJsonPath('data.booking.join_minutes_before', 10);

        $this->assertStringNotContainsString('super-secret-cert', $res->getContent());
        $this->assertArrayHasKey('emergency_notice', $res->json('data'));
    }

    public function test_specialties_list_hides_archived_ones_and_counts_bookable_doctors(): void
    {
        $general = Specialty::create(['name' => 'General Medicine']);
        Specialty::create(['name' => 'Retired', 'status' => 'archived']);
        $this->doctor(['specialty_id' => $general->id]);
        $inactive = $this->doctor(['specialty_id' => $general->id]);
        $inactive->forceFill(['status' => 'inactive'])->save();

        $data = $this->getJson('/api/v1/specialties')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('General Medicine', $data[0]['name']);
        $this->assertSame(1, $data[0]['doctors_count']);
    }

    public function test_only_active_approved_doctors_are_listed_and_contact_details_are_hidden(): void
    {
        $visible = $this->doctor();
        $inactive = $this->doctor();
        $inactive->forceFill(['status' => 'inactive'])->save();
        $this->doctor(['approval_status' => 'pending']);
        $invited = $this->doctor();
        $invited->forceFill(['status' => 'invited'])->save();

        $res = $this->getJson('/api/v1/doctors')->assertOk();
        $ids = collect($res->json('data'))->pluck('id');

        $this->assertSame([$visible->id], $ids->all());
        $this->assertStringNotContainsString($visible->email, $res->getContent());
        $this->assertArrayNotHasKey('email', $res->json('data.0'));
        $this->assertArrayNotHasKey('phone', $res->json('data.0'));
    }

    public function test_doctor_search_and_filters(): void
    {
        $psych = Specialty::create(['name' => 'Psychiatry']);
        $derm = Specialty::create(['name' => 'Dermatology']);
        $a = $this->doctor(['specialty_id' => $psych->id, 'consultation_fee' => 1500, 'experience_years' => 15]);
        $b = $this->doctor(['specialty_id' => $derm->id, 'consultation_fee' => 400, 'experience_years' => 3]);
        $a->forceFill(['name' => 'Dr. Asha Menon'])->save();
        $b->forceFill(['name' => 'Dr. Ravi Kumar'])->save();

        $this->assertSame([$a->id], collect($this->getJson('/api/v1/doctors?q=asha')->json('data'))->pluck('id')->all());
        $this->assertSame([$b->id], collect($this->getJson('/api/v1/doctors?q=dermato')->json('data'))->pluck('id')->all());
        $this->assertSame([$a->id], collect($this->getJson("/api/v1/doctors?specialty_id={$psych->id}")->json('data'))->pluck('id')->all());
        $this->assertSame([$b->id], collect($this->getJson('/api/v1/doctors?fee_max=500')->json('data'))->pluck('id')->all());
        $this->assertSame([$a->id, $b->id], collect($this->getJson('/api/v1/doctors?sort=fee_desc')->json('data'))->pluck('id')->all());
        $this->assertSame([$a->id, $b->id], collect($this->getJson('/api/v1/doctors?sort=experience')->json('data'))->pluck('id')->all());
        $this->assertSame([], $this->getJson('/api/v1/doctors?q=nobody')->json('data'));
    }

    public function test_search_and_specialty_filter_combine_and_clearing_the_search_restores_the_category(): void
    {
        $psych = Specialty::create(['name' => 'Psychiatry']);
        $derm = Specialty::create(['name' => 'Dermatology']);
        $a = $this->doctor(['specialty_id' => $psych->id]);
        $b = $this->doctor(['specialty_id' => $derm->id]);
        $c = $this->doctor(['specialty_id' => $derm->id]);
        $a->forceFill(['name' => 'Dr. Asha Menon'])->save();
        $b->forceFill(['name' => 'Dr. Meera Nair'])->save();
        $c->forceFill(['name' => 'Dr. Ravi Kumar'])->save();

        $ids = fn (string $qs) => collect($this->getJson("/api/v1/doctors?$qs")->json('data'))->pluck('id')->all();

        $this->assertSame([$b->id], $ids("specialty_id={$derm->id}&q=meera"));
        $this->assertSame([], $ids("specialty_id={$psych->id}&q=meera")); // right name, wrong category
        $this->assertSame([$b->id, $c->id], $ids("specialty_id={$derm->id}")); // search cleared: whole category
        $this->assertSame([$b->id, $c->id], $ids("specialty_id={$derm->id}&q=dermatology")); // search by specialty name
        $this->assertCount(3, $ids(''));
    }

    public function test_pages_never_repeat_or_skip_a_doctor_even_when_the_sort_key_ties(): void
    {
        $expected = [];
        for ($i = 0; $i < 5; $i++) {
            $expected[] = $this->doctor(['experience_years' => 10])->id; // identical sort key
        }

        $pages = collect([1, 2, 3])->flatMap(
            fn (int $p) => collect($this->getJson("/api/v1/doctors?sort=experience&per_page=2&page=$p")->json('data'))->pluck('id')
        );

        $this->assertCount(5, $pages->unique());
        $this->assertEqualsCanonicalizing($expected, $pages->all());
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $this->doctor();
        $this->assertSame([], $this->getJson('/api/v1/doctors?q=%25')->json('data'));
    }

    public function test_doctor_detail_404s_for_non_bookable_doctors(): void
    {
        $doctor = $this->doctor();
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertOk()->assertJsonPath('data.id', $doctor->id)->assertJsonPath('data.duration_minutes', 30);

        $doctor->forceFill(['status' => 'inactive'])->save();
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertNotFound();
        $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=2026-11-05")->assertNotFound();

        $patient = $this->patient();
        $this->getJson("/api/v1/doctors/{$patient->id}")->assertNotFound(); // not a doctor at all
    }

    public function test_dates_and_slots_come_from_the_backend_and_flag_unavailable_times(): void
    {
        $doctor = $this->doctor();
        $date = $this->slot(3, '00:00')->setTimezone('Asia/Kolkata')->toDateString();

        $slots = $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date}")->assertOk()
            ->assertJsonPath('meta.timezone', 'Asia/Kolkata')->assertJsonPath('meta.duration_minutes', 30)->json('data');

        $this->assertCount(14, $slots);
        $this->assertSame('09:00', $slots[0]['start_local']);
        $this->assertTrue($slots[0]['available']);
        $this->assertNotContains('13:00', array_column($slots, 'start_local')); // break

        $dates = $this->getJson("/api/v1/doctors/{$doctor->id}/dates")->assertOk()->json('data');
        $this->assertContains($date, array_column($dates, 'date'));

        DoctorUnavailableDate::create(['doctor_id' => $doctor->id, 'starts_at' => $this->slot(3, '00:00'), 'ends_at' => $this->slot(4, '00:00')]);
        $this->assertSame([], $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date={$date}")->json('data'));
        $this->assertNotContains($date, array_column($this->getJson("/api/v1/doctors/{$doctor->id}/dates")->json('data'), 'date'));
    }

    public function test_slots_require_a_valid_date(): void
    {
        $doctor = $this->doctor();
        $this->getJson("/api/v1/doctors/{$doctor->id}/slots")->assertJsonValidationErrors('date');
        $this->getJson("/api/v1/doctors/{$doctor->id}/slots?date=tomorrow")->assertJsonValidationErrors('date');
    }
}
