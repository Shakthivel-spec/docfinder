<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Video\VideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Consultation room endpoints, shared by the mobile API and the web portals.
 * Every action authorises participation first; credentials come only from VideoService.
 */
class VideoController extends Controller
{
    public function __construct(private readonly VideoService $video) {}

    public function status(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('join', $appointment);

        return response()->json(['data' => $this->video->joinStatus($appointment->load('videoSession'), $request->user())]);
    }

    /** Patient or doctor checks in for the consultation (window: room opens until it closes). Idempotent; never changes the status. */
    public function checkIn(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('join', $appointment);
        $result = $this->video->checkIn($appointment->load('videoSession'), $request->user(), $this->client($request));

        return response()->json([
            'message' => $result['already'] ? 'You are already checked in.' : 'You are checked in.',
            'data' => $this->video->joinStatus($result['appointment'], $request->user()),
        ]);
    }

    public function joinToken(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('join', $appointment);

        $credentials = $this->video->issueJoinToken($appointment->load('videoSession'), $request->user(), $this->client($request));

        // Never cache credentials.
        return response()->json(['data' => $credentials])->header('Cache-Control', 'no-store');
    }

    public function start(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('join', $appointment);
        $session = $this->video->start($appointment->load('videoSession'), $request->user(), $this->client($request));

        return response()->json(['data' => $this->session($session)]);
    }

    public function end(Request $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('join', $appointment);
        $request->validate(['hangup' => ['nullable', 'boolean']]);
        // hangup=true is the End button: it ends the call for both participants. Without it this is a plain leave.
        $session = $this->video->end($appointment, $request->user(), $this->client($request), $request->boolean('hangup'));

        return response()->json(['data' => $this->session($session)]);
    }

    /** Mobile apps send X-Client-Platform: android|ios; anything else is recorded as web (the service whitelists it). */
    private function client(Request $request): ?string
    {
        return $request->header('X-Client-Platform');
    }

    private function session(\App\Models\VideoSession $session): array
    {
        return [
            'status' => $session->status->value,
            'started_at' => $session->started_at?->utc()->toIso8601String(),
            'ended_at' => $session->ended_at?->utc()->toIso8601String(),
            'duration_seconds' => $session->duration_seconds,
            'end_reason' => $session->end_reason,
            'ended_by' => $session->ended_by,
        ];
    }
}
