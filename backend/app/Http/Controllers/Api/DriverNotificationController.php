<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PodNotification;
use Illuminate\Http\Request;

/**
 * Notifikasi in-app driver (lihat migration create_pod_notifications_table)
 * — menutup bel di home_screen.dart yang sebelumnya jujur menyatakan belum
 * ada backend-nya sama sekali. Terpisah dari NotificationController milik
 * TMS (beda tabel, beda audiens).
 */
class DriverNotificationController extends Controller
{
    /** GET /api/drivers/me/notifications */
    public function index(Request $request)
    {
        $driver = $request->user();

        $notifications = PodNotification::query()
            ->where('pod_driver_id', $driver->id)
            ->latest('created_at')
            ->paginate($request->integer('per_page', 20));

        $unreadCount = PodNotification::query()
            ->where('pod_driver_id', $driver->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $notifications->items(),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    /** POST /api/drivers/me/notifications/{id}/read */
    public function markRead(Request $request, int $id)
    {
        $notification = PodNotification::query()
            ->where('pod_driver_id', $request->user()->id)
            ->findOrFail($id);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json($notification);
    }

    /** POST /api/drivers/me/notifications/read-all */
    public function markAllRead(Request $request)
    {
        PodNotification::query()
            ->where('pod_driver_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'OK']);
    }
}
