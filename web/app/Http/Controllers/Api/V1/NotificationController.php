<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);
        $page = $request->user()->notifications()->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($n) => [
                'id' => $n->id,
                'kind' => $n->data['kind'] ?? null,
                'title' => $n->data['title'] ?? 'Notification',
                'body' => $n->data['body'] ?? '',
                'appointment_id' => $n->data['appointment_id'] ?? null,
                'route' => $n->data['route'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->utc()->toIso8601String(),
            ])->values(),
            'meta' => [
                'unread' => $request->user()->unreadNotifications()->count(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->json(['message' => 'Marked as read.']);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.', 'meta' => ['unread' => 0]]);
    }

    /**
     * Removes one notification from the caller's inbox. Only the inbox entry goes: payment, appointment and audit
     * records (and the delivery log) are separate tables and are never touched.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->delete();

        return response()->json([
            'message' => 'Notification removed.',
            'meta' => ['unread' => $request->user()->unreadNotifications()->count()],
        ]);
    }

    /** "Clear all": empties the caller's own inbox (never anyone else's), read or unread. */
    public function clear(Request $request): JsonResponse
    {
        $removed = $request->user()->notifications()->delete();

        return response()->json(['message' => 'Notifications cleared.', 'meta' => ['removed' => $removed, 'unread' => 0]]);
    }
}
