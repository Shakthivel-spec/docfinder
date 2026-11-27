<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The signed-in admin's own notifications (new appointments, payments, doctor availability...). Read all and Clear all
 * affect only the caller's inbox rows; payment, appointment and audit records live in other tables and are untouched.
 */
class InboxController extends Controller
{
    public function index(Request $request, SettingsService $settings): View
    {
        $user = $request->user();

        return view('admin.inbox', [
            'area' => $user->role->value,
            'items' => $user->notifications()->paginate($this->perPage($request, 20))->withQueryString(),
            'unread' => $user->unreadNotifications()->count(),
            'timezone' => $settings->timezone(),
        ]);
    }

    /** Opens one notification: marks it read, then goes to what it is about (only to an in-console address). */
    public function open(Request $request, string $id): RedirectResponse
    {
        $n = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $n->markAsRead();
        $route = (string) ($n->data['route'] ?? '');

        if ($request->user()->isDoctor() || $request->user()->isPatient()) {
            // The app's deep links ("/doctor/appointment/5", "/support/3", "/room/5") map to their web pages; anything else lands on the inbox.
            $area = $request->user()->role->value;
            if (preg_match('#^/(?:doctor|patient)/appointment/(\d+)$#', $route, $m) || preg_match('#^/room/(\d+)$#', $route, $m)) {
                return redirect()->route("{$area}.appointments.show", $m[1]);
            }
            if (preg_match('#^/(?:doctor|patient)/support/(\d+)$#', $route, $m)) {
                return redirect()->route("{$area}.support.show", $m[1]);
            }

            return redirect()->route("{$area}.inbox.index");
        }

        // Only paths inside the console; never an arbitrary address.
        return preg_match('#^/admin(/[A-Za-z0-9_\-/]*)?$#', $route) ? redirect($route) : redirect()->route('admin.inbox.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->delete();

        return back()->with('success', 'Notification removed.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->user()->notifications()->delete();

        return back()->with('success', 'Notifications cleared.');
    }
}
