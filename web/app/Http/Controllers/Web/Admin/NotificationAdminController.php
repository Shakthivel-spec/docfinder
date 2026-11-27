<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Services\AuditService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationAdminController extends Controller
{
    public const PLACEHOLDERS = ['{recipient_name}', '{other_party}', '{when}', '{mode}', '{reference}', '{status}', '{join_minutes}', '{patient_name}', '{doctor_name}', '{date}', '{start_time}', '{end_time}', '{tz}', '{mode_label}'];

    public function index(Request $request, SettingsService $settings): View
    {
        $request->validate(['status' => ['nullable', 'in:sent,failed,skipped'], 'channel' => ['nullable', 'in:mail,database,fcm']]);

        return view('admin.notifications.index', [
            'templates' => NotificationTemplate::orderBy('id')->get(),
            'logs' => NotificationLog::with('user')
                ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
                ->when($request->query('channel'), fn ($q, $v) => $q->where('channel', $v))
                ->latest('id')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only('status', 'channel'),
            'timezone' => $settings->timezone(),
            'channels' => [
                'mail' => (bool) config('doctorapp.mail_notifications_enabled'),
                'fcm' => (bool) config('doctorapp.fcm.enabled'),
            ],
        ]);
    }

    public function edit(NotificationTemplate $template): View
    {
        return view('admin.notifications.edit', ['template' => $template, 'placeholders' => self::PLACEHOLDERS]);
    }

    public function update(Request $request, NotificationTemplate $template, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:3000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        $original = $template->only('subject', 'body', 'is_active');
        $template->update($data);
        $audit->recordChanges('notification_template.updated', $template, $original);

        return redirect()->route('admin.notifications.index')->with('success', 'Template saved. It is used for the email channel; push and in-app text stay generic by design.');
    }
}
