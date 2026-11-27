<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Video\VideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Check in" on the web for the patient and the doctor of an appointment. The same VideoService rules as the app's
 * POST /api/v1/appointments/{id}/check-in: only a participant, only while the room window is open, once (a repeat is a no-op),
 * and it never changes the appointment status. What either side does shows on the other side and in the app.
 */
class CheckInController extends Controller
{
    public function store(Request $request, VideoService $video, int $appointment): RedirectResponse
    {
        // Another person's appointment is a 404, exactly like a missing one.
        $a = Appointment::query()->forParticipant($request->user())->with('videoSession')->findOrFail($appointment);

        $result = $video->checkIn($a, $request->user(), 'web');

        return back()->with('success', $result['already']
            ? 'You are already checked in.'
            : 'You are checked in. To start the video call, open the '.config('app.name').' app and tap Join consultation.');
    }
}
