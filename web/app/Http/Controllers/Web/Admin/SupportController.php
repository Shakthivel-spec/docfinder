<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\SupportRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\SettingsService;
use App\Services\SupportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Support requests from patients and doctors, in the admin console. A hospital admin sees only their hospital's requests, a
 * super admin all of them (support_requests.hospital_id). Reading needs the appointments.view permission, answering and
 * changing a request needs appointments.update (support is part of managing appointments).
 */
class SupportController extends Controller
{
    public function __construct(
        private readonly SupportService $support,
        private readonly SettingsService $settings,
        private readonly AuditService $audit,
        private readonly BookingService $bookings,
    ) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(SupportRequest::STATUSES)), 'string'],
            'category' => ['nullable', Rule::in(array_keys(SupportRequest::CATEGORIES))],
            'patient' => ['nullable', 'string', 'max:100'],
            'doctor' => ['nullable', 'string', 'max:100'],
            'assigned' => ['nullable', 'in:me,none'],
            'unread' => ['nullable', 'boolean'],
        ]);
        $admin = $request->user();

        $requests = SupportRequest::query()->visibleToAdmin($admin)->with(['requester', 'assignee', 'appointment.patient', 'appointment.doctor'])
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($f['category'] ?? null, fn (Builder $q, $c) => $q->where('category', $c))
            ->when(($f['assigned'] ?? null) === 'me', fn (Builder $q) => $q->where('assigned_to', $admin->id))
            ->when(($f['assigned'] ?? null) === 'none', fn (Builder $q) => $q->whereNull('assigned_to'))
            ->when($request->boolean('unread'), fn (Builder $q) => $q->unreadForStaff())
            ->when(trim((string) ($f['q'] ?? '')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('support_requests.reference', 'like', $like)
                    ->orWhereHas('appointment', fn (Builder $a) => $a->where('reference', 'like', $like))
                    ->orWhereHas('requester', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            // Filter by the patient / the doctor of the appointment the request is about (or the person who wrote it).
            ->when(trim((string) ($f['patient'] ?? '')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereHas('appointment.patient', fn (Builder $u) => $u->where('name', 'like', $like))
                    ->orWhere(fn (Builder $r) => $r->where('requester_role', 'patient')->whereHas('requester', fn (Builder $u) => $u->where('name', 'like', $like))));
            })
            ->when(trim((string) ($f['doctor'] ?? '')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereHas('appointment.doctor', fn (Builder $u) => $u->where('name', 'like', $like))
                    ->orWhere(fn (Builder $r) => $r->where('requester_role', 'doctor')->whereHas('requester', fn (Builder $u) => $u->where('name', 'like', $like))));
            })
            ->orderByRaw("FIELD(status, 'open', 'in_progress', 'waiting_for_user', 'resolved', 'closed')")
            ->orderByDesc('last_message_at')->paginate($this->perPage($request, 20))->withQueryString();

        return view('admin.support.index', [
            'requests' => $requests, 'filters' => $f + ['unread' => $request->boolean('unread')],
            'timezone' => $this->settings->timezone(),
            'unreadCount' => $this->support->unreadForStaff($admin),
        ]);
    }

    public function show(Request $request, SupportRequest $supportRequest): View
    {
        $r = $this->scoped($request, $supportRequest)->load(['requester', 'assignee', 'appointment.patient', 'appointment.doctor.doctorProfile']);
        $messages = $r->messages()->with('sender')->get();
        $this->support->markReadByStaff($r);

        $a = $r->appointment;
        $admin = $request->user();

        return view('admin.support.show', [
            'r' => $r, 'messages' => $messages, 'a' => $a, 'timezone' => $this->settings->timezone(),
            'assignable' => User::query()->active()->where('role', 'admin')
                ->where(fn (Builder $q) => $q->where('is_super_admin', true)->orWhere('hospital_id', $r->hospital_id))->orderBy('name')->get(['id', 'name']),
            // What the admin may do about the appointment, straight from the rules (the actions re-check on the server).
            'canChangeTime' => $a && $admin->isSuperAdmin() && $this->bookings->timeOverrideBlocker($a) === null,
            'canCancel' => $a && $admin->hasPermission('appointments.update') && $this->bookings->cancelBlocker($a, $admin) === null,
        ]);
    }

    public function reply(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $r = $this->scoped($request, $supportRequest);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.SupportService::MAX_LENGTH],
            'status' => ['nullable', Rule::in(array_keys(SupportRequest::STATUSES))],
        ]);

        $this->support->reply($r, $request->user(), $data['message']);
        if (filled($data['status'] ?? null) && $data['status'] !== $r->fresh()->status) {
            $this->support->setStatus($r->fresh(), $request->user(), $data['status']);
        }
        $this->audit->record('support.replied', $r, new: ['status' => $r->fresh()->status]);

        return back()->with('success', 'Reply sent. The '.$r->requester_role.' was notified.');
    }

    public function status(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $r = $this->scoped($request, $supportRequest);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(SupportRequest::STATUSES))], 'note' => ['nullable', 'string', 'max:500']]);
        $old = $r->status;

        $this->support->setStatus($r, $request->user(), $data['status'], $data['note'] ?? null);
        $this->audit->record('support.status_changed', $r, ['status' => $old], ['status' => $data['status']]);

        return back()->with('success', 'Status changed. The '.$r->requester_role.' was notified.');
    }

    public function assign(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $r = $this->scoped($request, $supportRequest);
        $data = $request->validate(['assignee_id' => ['nullable', 'integer']]);
        $assignee = filled($data['assignee_id'] ?? null) ? User::query()->find($data['assignee_id']) : null;

        $this->support->assign($r, $request->user(), $assignee);
        $this->audit->record('support.assigned', $r, new: ['assigned_to' => $assignee?->id]);

        return back()->with('success', $assignee ? "Assigned to {$assignee->name}." : 'Unassigned.');
    }

    /** A hospital admin cannot open another hospital's request (404, as if it did not exist). */
    private function scoped(Request $request, SupportRequest $r): SupportRequest
    {
        $hospitalId = $request->user()->scopedHospitalId();
        abort_unless($hospitalId === null || $hospitalId === $r->hospital_id, 404);

        return $r;
    }
}
