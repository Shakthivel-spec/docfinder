<?php

/*
 * Reads worker results and checks database invariants. Usage: php verify.php <tasks.json> <dir>
 * Prints a JSON summary and exits non-zero on any violated invariant.
 */

use App\Models\Appointment;

require __DIR__.'/bootstrap.php';

[, $tasksFile, $dir] = $argv;
$spec = json_decode(file_get_contents($tasksFile), true);
$scenario = $spec['scenario'];
$n = count($spec['tasks']);

$results = [];
foreach (glob("{$dir}/result-*.json") as $file) {
    $results[] = json_decode(file_get_contents($file), true);
}

$count = fn (string $outcome) => count(array_filter($results, fn ($r) => $r['outcome'] === $outcome));
$booked = $count('booked');
$rejected = $count('slot_unavailable') + count(array_filter($results, fn ($r) => str_starts_with($r['outcome'], 'rule:')));
$errors = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));

$active = Appointment::query()->whereIn('status', ['confirmed', 'pending_payment', 'in_progress'])->get();
$failures = [];

if (count($results) !== $n) {
    $failures[] = 'only '.count($results)." of {$n} workers reported";
}
if ($errors) {
    $failures[] = 'unexpected errors: '.json_encode($errors);
}

// Universal invariant: no doctor has two overlapping active appointments, and no duplicate slot locks.
foreach ($active->groupBy('doctor_id') as $doctorId => $list) {
    $sorted = $list->sortBy('starts_at')->values();
    for ($i = 1; $i < $sorted->count(); $i++) {
        $prev = $sorted[$i - 1];
        $buffer = max($prev->buffer_minutes, $sorted[$i]->buffer_minutes);
        if ($sorted[$i]->starts_at < $prev->ends_at->addMinutes($buffer)) {
            $failures[] = "doctor {$doctorId} has overlapping appointments {$prev->id} and {$sorted[$i]->id}";
        }
    }
}
$locks = $active->pluck('slot_lock');
if ($locks->count() !== $locks->unique()->count()) {
    $failures[] = 'duplicate slot_lock values';
}

$expect = match ($scenario) {
    'same_slot', 'same_patient' => ['booked' => 1],
    'distinct_slots' => ['booked' => $n],
    'overlap_buffer' => ['booked' => 2],
};
if ($booked !== $expect['booked']) {
    $failures[] = "expected {$expect['booked']} successful booking(s) but {$booked} succeeded";
}
if ($active->count() !== $booked) {
    $failures[] = "database holds {$active->count()} active appointment(s) but {$booked} workers reported success";
}

$ms = array_column($results, 'ms');
echo json_encode([
    'scenario' => $scenario, 'workers' => $n, 'booked' => $booked, 'rejected' => $rejected, 'errors' => count($errors),
    'active_in_db' => $active->count(), 'max_ms' => $ms ? max($ms) : null, 'ok' => $failures === [], 'failures' => $failures,
], JSON_PRETTY_PRINT)."\n";

exit($failures === [] ? 0 : 1);
