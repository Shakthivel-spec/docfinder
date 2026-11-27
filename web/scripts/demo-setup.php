<?php

/*
|--------------------------------------------------------------------------
| Demo helper (development database only)
|--------------------------------------------------------------------------
|   php scripts/demo-setup.php [minutes-from-now=2] [patient-email=priya@doctorapp.test] [doctor-email=asha@doctorapp.test]
|
|  1. gives every seeded doctor who has no photo one of the licensed hero photos (public/images/hero, see CREDITS.md);
|  2. creates a confirmed VIDEO appointment between the doctor and the patient starting in N minutes, so the join
|     window (10 min before to 15 min after) and consultation notes are open right now.
|
| It refuses to run unless APP_ENV is local/testing, because it writes appointments directly.
*/

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! in_array(config('app.env'), ['local', 'testing'], true)) {
    fwrite(STDERR, "Refusing to run: APP_ENV must be local or testing.\n");
    exit(1);
}

$minutes = (int) ($argv[1] ?? 2);
$patient = User::where('email', $argv[2] ?? 'priya@doctorapp.test')->firstOrFail();
$doctor = User::where('email', $argv[3] ?? 'asha@doctorapp.test')->firstOrFail();

// 1. Doctor photos (women: female photo, men: male photo), copied to the public disk under a random name.
$images = ['f' => public_path('images/hero/doctor-female.webp'), 'm' => public_path('images/hero/doctor-male.webp')];
$female = ['asha', 'meera'];
foreach (DoctorProfile::with('user')->whereNull('profile_photo')->get() as $profile) {
    $first = strtolower(explode('@', $profile->user->email)[0]);
    $file = $images[in_array($first, $female, true) ? 'f' : 'm'];
    if (! is_file($file)) {
        continue;
    }
    $path = 'doctors/'.bin2hex(random_bytes(20)).'.webp';
    Storage::disk('public')->put($path, file_get_contents($file));
    $profile->forceFill(['profile_photo' => $path])->save();
    echo "photo set for {$profile->user->email}\n";
}

// 2. A live consultation. First tidy: earlier demo appointments of the same pair that are already over stop showing on
// the doctor's "Today" list (completed), so the demo screen only has the live one.
Appointment::where('doctor_id', $doctor->id)->where('patient_id', $patient->id)
    ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::InProgress->value])
    ->where('starts_at', '<', now()->subMinutes(5))->update(['status' => AppointmentStatus::Completed->value]);

$start = CarbonImmutable::now()->addMinutes($minutes);
$appointment = Appointment::create([
    'reference' => 'DA-'.strtoupper(substr(md5(uniqid('', true)), 0, 8)),
    'patient_id' => $patient->id,
    'doctor_id' => $doctor->id,
    'specialty_id' => $doctor->doctorProfile->specialty_id,
    'mode' => ConsultationMode::Video,
    'starts_at' => $start->utc(),
    'ends_at' => $start->addMinutes(30)->utc(),
    'status' => AppointmentStatus::Confirmed,
    'duration_minutes' => 30,
    'fee_amount' => $doctor->doctorProfile->consultation_fee,
    'currency' => 'INR',
]);
$appointment->videoSession()->create(['provider' => 'agora', 'provider_room_id' => 'room_'.bin2hex(random_bytes(8))]);

echo "appointment #{$appointment->id} {$appointment->reference}: {$doctor->name} with {$patient->name} at ".$start->setTimezone(config('doctorapp.defaults.timezone'))->format('H:i')." (join window open now)\n";
