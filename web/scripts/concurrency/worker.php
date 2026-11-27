<?php

/*
 * One racing booking attempt. Usage: php worker.php <tasks.json> <index> <dir>
 * Writes <dir>/ready-<i>, waits for <dir>/go, books, then writes <dir>/result-<i>.json.
 */

use App\Enums\ConsultationMode;
use App\Exceptions\BookingRuleException;
use App\Exceptions\SlotUnavailableException;
use App\Models\User;
use Carbon\CarbonImmutable;

[, $tasksFile, $index, $dir] = $argv;
$index = (int) $index;

$app = require __DIR__.'/bootstrap.php';

$task = json_decode(file_get_contents($tasksFile), true)['tasks'][$index];
$patient = User::findOrFail($task['patient_id']);
$doctor = User::findOrFail($task['doctor_id']);
$service = app(App\Services\BookingService::class);

// Everything is loaded; signal readiness, then spin until the shared start signal.
file_put_contents("{$dir}/ready-{$index}", (string) getmypid());
while (! file_exists("{$dir}/go")) {
    usleep(200);
}

$t0 = microtime(true);
try {
    $appointment = $service->book($patient, $doctor, CarbonImmutable::parse($task['starts_at']), ConsultationMode::Video);
    $outcome = 'booked';
    $detail = $appointment->reference;
} catch (SlotUnavailableException $e) {
    $outcome = 'slot_unavailable';
    $detail = $e->errorCode;
} catch (BookingRuleException $e) {
    $outcome = 'rule:'.$e->errorCode;
    $detail = $e->getMessage();
} catch (Throwable $e) {
    $outcome = 'error';
    $detail = get_class($e).': '.$e->getMessage();
}

file_put_contents("{$dir}/result-{$index}.json", json_encode([
    'worker' => $index, 'outcome' => $outcome, 'detail' => $detail,
    'ms' => round((microtime(true) - $t0) * 1000), 'pid' => getmypid(),
]));
