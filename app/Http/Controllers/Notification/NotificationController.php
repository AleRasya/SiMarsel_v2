<?php

namespace App\Http\Controllers\Notification;

use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController
{
    public function unreadCount(): JsonResponse
    {
        abort_unless(config('notifications.enabled'), 404);
        $notifications = request()->user()->notifications();

        return response()->json(['data' => [
            'unread_count' => (clone $notifications)->whereNull('read_at')->count(),
            'latest_seq' => (int) (clone $notifications)->max('seq'),
        ]])->header('Cache-Control', 'no-store');
    }

    public function index(ListNotificationsRequest $request, NotificationService $notifications): JsonResponse
    {
        abort_unless(config('notifications.enabled'), 404);
        $query = $request->user()->notifications()->reorder()->orderByDesc('seq');
        if ($request->input('filter') === 'unread') {
            $query->whereNull('read_at');
        }
        if ($request->has('after_seq')) {
            $query->where('seq', '>', (int) $request->input('after_seq'));
        }
        if ($request->input('severity') === 'action') {
            $query->whereIn('type', NotificationService::ACTION_TYPES);
        }
        $module = $request->input('module', 'all');
        if ($module !== 'all') {
            $prefix = $module === 'system' ? 'markaz.%' : ($module === 'task' ? 'task.%' : 'content.%');
            $query->where('type', 'like', $prefix);
        }
        $page = $query->cursorPaginate((int) $request->input('per_page', 20));

        $data = $notifications->visibleData($page->getCollection(), $request->user());

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $item, int $index) => [
                'id' => $item->id, 'seq' => (int) $item->seq, 'type' => $item->type, 'data' => $data[$index],
                'read_at' => $item->read_at, 'created_at' => $item->created_at,
            ]),
            'meta' => ['next_cursor' => $page->nextCursor()?->encode(), 'prev_cursor' => $page->previousCursor()?->encode(), 'per_page' => $page->perPage()],
        ])->header('Cache-Control', 'no-store');
    }

    public function markRead(string $notification): JsonResponse
    {
        abort_unless(config('notifications.enabled'), 404);
        abort_unless((bool) preg_match('/\A[0-9a-f-]{36}\z/i', $notification), 404);
        $item = request()->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return response()->json(['data' => ['unread_count' => request()->user()->unreadNotifications()->count()]])->header('Cache-Control', 'no-store');
    }

    public function readAll(): JsonResponse
    {
        abort_unless(config('notifications.enabled'), 404);
        request()->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['unread_count' => 0]])->header('Cache-Control', 'no-store');
    }
}
