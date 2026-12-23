<?php

namespace App\Http\Controllers\Notification;

use App\Http\Requests\Notification\ListNotificationsRequest;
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
            'latest_id' => (clone $notifications)->latest('created_at')->value('id'),
        ]])->header('Cache-Control', 'no-store');
    }

    public function index(ListNotificationsRequest $request): JsonResponse
    {
        abort_unless(config('notifications.enabled'), 404);
        $query = $request->user()->notifications()->reorder()->orderByDesc('created_at')->orderByDesc('id');
        if ($request->input('filter') === 'unread') {
            $query->whereNull('read_at');
        }
        $module = $request->input('module', 'all');
        if ($module !== 'all') {
            $prefix = $module === 'system' ? 'markaz.%' : ($module === 'task' ? 'task.%' : 'content.%');
            $query->where('type', 'like', $prefix);
        }
        $page = $query->cursorPaginate((int) $request->input('per_page', 20));

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $item) => [
                'id' => $item->id, 'type' => $item->type, 'data' => $item->data,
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
