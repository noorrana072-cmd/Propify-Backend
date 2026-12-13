<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RenterNotificationController extends Controller
{
    public function renter_notification_index(Request $request)
    {
        $renter_id = $request->renter_id ?? $request->user_id;

        if (!$renter_id) {
            return response()->json([
                "message" => "renter_id is required"
            ], 400);
        }

        // ✅ unread count
        $unreadCount = DB::table('notifications')
            ->where('user_id', $renter_id)
            ->where('is_read', 0)
            ->count();

        // ✅ pagination (optional)
        $page = $request->page ?? 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;

        // ✅ notifications list
        $notifications = DB::table('notifications')
            ->where('user_id', $renter_id)
            ->orderBy('created_at', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(function ($item) {
                return [
                    "id" => $item->id,
                    "title" => $item->title,
                    "message" => $item->message,
                    "type" => $item->type,
                    "is_read" => (bool) $item->is_read,
                    "created_at" => $item->created_at
                ];
            });

        return response()->json([
            "unread_count" => $unreadCount,
            "data" => $notifications
        ]);
    }
    
    public function renter_markRead(Request $request)
    {
        $renter_id = $request->renter_id ?? $request->user_id;

        if (!$renter_id) {
            return response()->json([
                "message" => "renter_id is required"
            ], 400);
        }

        $notification_ids = $request->notification_ids ?? $request->input('notification_ids[]') ?? $request->input('notification_ids');
        if ($notification_ids && !is_array($notification_ids)) {
            $notification_ids = [$notification_ids];
        }
        $type = $request->type; // optional type filtering

        $query = DB::table('notifications')
            ->where('user_id', $renter_id)
            ->where('is_read', 0);

        if (!empty($notification_ids)) {
            $query->whereIn('id', $notification_ids);
        }

        if ($type) {
            $query->where('type', 'like', '%' . $type . '%');
        }

        $updated = $query->update([
            'is_read' => 1,
            'updated_at' => now()
        ]);

        return response()->json([
            "message" => "Notifications marked as read",
            "updated_count" => $updated
        ]);
    }

    public function renter_deleteNotification(Request $request)
    {
        $user_id = $request->user_id ?? $request->renter_id;
        $notification_id = $request->notification_id;

        if (!$user_id || !$notification_id) {
            return response()->json(["message" => "user_id and notification_id required"], 400);
        }

        $deleted = DB::table('notifications')
            ->where('user_id', $user_id)
            ->where('id', $notification_id)
            ->delete();

        return response()->json([
            "message" => "Notification deleted",
            "deleted_count" => $deleted
        ]);
    }
}