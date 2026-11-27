<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\SupportRequest;
use App\Services\SettingsService;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The patient's and the doctor's support pages on the web (/patient/support, /doctor/support): the same conversations as the
 * app's Support screen. A person only ever reaches their OWN requests; anything else is a 404.
 */
class SupportController extends Controller
{
    public function __construct(private readonly SupportService $support, private readonly SettingsService $settings) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('account.support.index', [
            'area' => $user->role->value,
            'requests' => SupportRequest::query()->where('requester_id', $user->id)->with('appointment')
                ->orderByDesc('last_message_at')->orderByDesc('id')->paginate(15),
            'unreadCount' => $this->support->unreadForUser($user),
            'timezone' => $this->settings->timezone(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('account.support.create', [
            'area' => $user->role->value,
            'categories' => SupportRequest::CATEGORIES,
            'appointments' => $this->recentAppointments($request),
            'selected' => $request->integer('appointment') ?: null,
            'category' => array_key_exists((string) $request->query('category'), SupportRequest::CATEGORIES) ? $request->query('category') : null,
            'timezone' => $this->settings->timezone(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupportRequest::CATEGORIES))],
            'message' => ['required', 'string', 'max:'.SupportService::MAX_LENGTH],
            'appointment_id' => ['nullable', 'integer'],
        ]);

        $result = $this->support->open($request->user(), $data['category'], $data['message'], $data['appointment_id'] ?? null);

        return redirect()->route($request->user()->role->value.'.support.show', $result['request']->id)
            ->with('success', $result['created'] ? 'Your request was sent to our support team. You will be notified when they reply.' : 'Your message was added to your open request.');
    }

    public function show(Request $request, int $id): View
    {
        $r = $this->mine($request, $id)->load(['appointment.doctor.doctorProfile', 'appointment.patient']);
        $messages = $r->messages()->get();
        $previouslyReadAt = $r->requester_read_at;
        $this->support->markReadByRequester($r);

        return view('account.support.show', [
            'area' => $request->user()->role->value,
            'r' => $r, 'messages' => $messages, 'previouslyReadAt' => $previouslyReadAt, 'timezone' => $this->settings->timezone(),
        ]);
    }

    public function message(Request $request, int $id): RedirectResponse
    {
        $r = $this->mine($request, $id);
        $data = $request->validate(['message' => ['required', 'string', 'max:'.SupportService::MAX_LENGTH]]);

        $this->support->reply($r, $request->user(), $data['message']);

        return redirect()->route($request->user()->role->value.'.support.show', $r->id)->with('success', 'Sent.');
    }

    private function mine(Request $request, int $id): SupportRequest
    {
        return SupportRequest::query()->where('requester_id', $request->user()->id)->findOrFail($id);
    }

    /** The person's own appointments to choose from: upcoming ones and those of the last 60 days. */
    private function recentAppointments(Request $request)
    {
        return Appointment::query()->forParticipant($request->user())->with(['patient', 'doctor.doctorProfile'])
            ->where('starts_at', '>=', now()->subDays(60))->orderByDesc('starts_at')->limit(40)->get();
    }
}
