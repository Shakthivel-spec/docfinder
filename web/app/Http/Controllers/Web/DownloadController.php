<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppRelease;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Public app download page. Shows only what the super admin published; never an internal path or URL. */
class DownloadController extends Controller
{
    public function __construct(private readonly AppRelease $release) {}

    public function show(): View
    {
        $r = $this->release->get();

        return view('pages.download', [
            'r' => $r,
            'apk' => $this->release->apkAvailable(),
            'play' => $this->release->playAvailable(),
            'screenshots' => collect(glob(public_path('images/app/*.{png,jpg,jpeg,webp}'), GLOB_BRACE) ?: [])
                ->map(fn ($p) => 'images/app/'.basename($p))->sort()->values()->all(),
        ]);
    }

    /** A stable, shareable address that forwards to the configured HTTPS APK (so the real URL can change without breaking links). */
    public function apk(): RedirectResponse
    {
        if (! $this->release->apkAvailable()) {
            return redirect()->route('download')->with('error', 'The download is not available right now.');
        }

        return redirect()->away($this->release->get()['apk_url']);
    }
}
