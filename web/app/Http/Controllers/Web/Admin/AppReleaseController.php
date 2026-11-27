<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\AppRelease;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Super admin: what the public /download page offers (APK URL, Play Store URL, version, notes, on/off). */
class AppReleaseController extends Controller
{
    public function __construct(private readonly AppRelease $release, private readonly AuditService $audit) {}

    public function edit(): View
    {
        return view('admin.app-release', ['r' => $this->release->get(), 'available' => $this->release->available()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'download_enabled' => ['nullable', 'boolean'],
            'apk_url' => ['nullable', 'url:https', 'max:500', fn ($attr, $value, $fail) => ! $value || $this->release->isSafePublicUrl($value) || $fail('Use a public https:// address with a real domain name (not an IP address, localhost or an internal host).')],
            'play_store_url' => ['nullable', 'url:https', 'max:500', fn ($attr, $value, $fail) => ! $value || $this->release->isSafePublicUrl($value) || $fail('Use a public https:// address.')],
            'version' => ['required_if:download_enabled,1', 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.+\-]+$/'],
            'min_android' => ['nullable', 'string', 'max:60'],
            'size_mb' => ['nullable', 'numeric', 'min:0.1', 'max:2000'],
            'released_on' => ['nullable', 'date'],
            'release_notes' => ['nullable', 'string', 'max:2000'],
            'sha256' => ['nullable', 'regex:/^[A-Fa-f0-9]{64}$/'],
        ]);
        $data['download_enabled'] = $request->boolean('download_enabled');
        if ($data['download_enabled'] && blank($data['apk_url'] ?? null) && blank($data['play_store_url'] ?? null)) {
            return back()->withInput()->withErrors(['apk_url' => 'Add an APK link or a Play Store link before turning the download on.']);
        }

        $before = $this->release->get();
        $this->release->save($data);
        $this->audit->record('app_release.updated', null, collect($before)->only(['version', 'download_enabled'])->all(), collect($data)->only(['version', 'download_enabled'])->all());

        return back()->with('success', 'Download page updated.');
    }
}
