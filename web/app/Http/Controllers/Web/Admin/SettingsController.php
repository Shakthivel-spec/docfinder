<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\ConsultationMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Services\AuditService;
use App\Services\SettingsService;
use App\Services\Video\VideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(SettingsService $settings): View
    {
        return view('admin.settings', [
            'settings' => $settings->all(),
            'allModes' => collect(ConsultationMode::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all(),
            'videoProvider' => config('doctorapp.video.provider'),
            'videoConfigured' => app(VideoService::class)->isConfigured(),
            'fcmEnabled' => (bool) config('doctorapp.fcm.enabled'),
        ]);
    }

    public function update(SettingsRequest $request, SettingsService $settings, AuditService $audit): RedirectResponse
    {
        $old = $settings->all();
        $new = $request->settings();

        $settings->update($new);

        $changed = collect($new)->filter(fn ($v, $k) => ($old[$k] ?? null) !== $v);
        if ($changed->isNotEmpty()) {
            $audit->record('settings.updated', null, $changed->keys()->mapWithKeys(fn ($k) => [$k => $old[$k] ?? null])->all(), $changed->all());
        }

        return back()->with('success', 'Settings saved. New rules apply to future bookings; existing appointments keep their snapshot.');
    }
}
