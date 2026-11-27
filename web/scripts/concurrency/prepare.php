<?php

/*
 * Resets the test database and creates fixtures for a concurrency scenario.
 * Usage: php prepare.php <scenario> <workers> <out.json>
 *   same_slot      N patients race for ONE slot of ONE doctor            -> exactly 1 must win
 *   distinct_slots N patients each book a DIFFERENT slot of one doctor   -> all must win (no deadlocks)
 *   overlap_buffer N patients race for adjacent slots that the buffer makes conflict-free/conflicting
 *   same_patient   ONE patient races for the same time with N doctors    -> exactly 1 must win
 */

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

$app = require __DIR__.'/bootstrap.php';

[, $scenario, $workers, $out] = $argv;
$workers = (int) $workers;

Artisan::call('migrate:fresh', ['--force' => true]);

$tz = app(App\Services\SettingsService::class)->timezone();
$day = CarbonImmutable::now($tz)->addDays(3)->startOfDay();
$at = fn (string $hm) => $day->setTimeFromTimeString($hm)->utc()->toIso8601String();

$tasks = [];

switch ($scenario) {
    case 'same_slot':
        $doctor = User::factory()->doctor()->create();
        for ($i = 0; $i < $workers; $i++) {
            $tasks[] = ['doctor_id' => $doctor->id, 'patient_id' => User::factory()->patient()->create()->id, 'starts_at' => $at('10:00')];
        }
        break;

    case 'distinct_slots':
        $doctor = User::factory()->doctor(['duration_minutes' => 15], false)->create();
        foreach (range(0, 6) as $d) {
            App\Models\DoctorAvailability::create(['doctor_id' => $doctor->id, 'weekday' => $d, 'start_time' => '08:00', 'end_time' => '20:00', 'type' => 'work']);
        }
        for ($i = 0; $i < $workers; $i++) {
            $start = $day->setTime(9, 0)->addMinutes(15 * $i)->utc()->toIso8601String();
            $tasks[] = ['doctor_id' => $doctor->id, 'patient_id' => User::factory()->patient()->create()->id, 'starts_at' => $start];
        }
        break;

    case 'overlap_buffer':
        // 30-minute sessions with a 15-minute buffer: grid is 09:00, 09:45, 10:30...
        // Workers hit only 09:00 and 09:45 alternately: exactly one winner per slot -> 2 successes.
        $doctor = User::factory()->doctor(['duration_minutes' => 30, 'buffer_minutes' => 15])->create();
        for ($i = 0; $i < $workers; $i++) {
            $tasks[] = ['doctor_id' => $doctor->id, 'patient_id' => User::factory()->patient()->create()->id, 'starts_at' => $at($i % 2 === 0 ? '09:00' : '09:45')];
        }
        break;

    case 'same_patient':
        $patient = User::factory()->patient()->create();
        for ($i = 0; $i < $workers; $i++) {
            $doctor = User::factory()->doctor()->create();
            $tasks[] = ['doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'starts_at' => $at('10:00')];
        }
        break;

    default:
        fwrite(STDERR, "Unknown scenario {$scenario}\n");
        exit(1);
}

file_put_contents($out, json_encode(['scenario' => $scenario, 'tasks' => $tasks], JSON_PRETTY_PRINT));
echo "prepared {$scenario}: ".count($tasks)." tasks\n";
