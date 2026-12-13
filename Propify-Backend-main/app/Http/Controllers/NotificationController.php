<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * NotificationController
 *
 * Routes (api.php mein add karo):
 *
 *   // Manager
 *   Route::get('manager/notifications',        [NotificationController::class, 'getList']);
 *   Route::post('manager/notifications/read',  [NotificationController::class, 'markRead']);
 *   Route::post('manager/notifications/delete',[NotificationController::class, 'deleteOne']);
 *   Route::get('manager/notifications/unread-count', [NotificationController::class, 'unreadCount']);
 *
 *   // Owner
 *   Route::get('owner/notifications',          [NotificationController::class, 'getList']);
 *   Route::post('owner/notifications/read',    [NotificationController::class, 'markRead']);
 *   Route::post('owner/notifications/delete',  [NotificationController::class, 'deleteOne']);
 *   Route::get('owner/notifications/unread-count', [NotificationController::class, 'unreadCount']);
 *
 *   // Vendor
 *   Route::get('vendor/notifications',         [NotificationController::class, 'getList']);
 *   Route::post('vendor/notifications/read',   [NotificationController::class, 'markRead']);
 *   Route::post('vendor/notifications/delete', [NotificationController::class, 'deleteOne']);
 *   Route::get('vendor/notifications/unread-count', [NotificationController::class, 'unreadCount']);
 *
 *   // FCM Token Save Route
 *   Route::post('save_fcm_token', [NotificationController::class, 'saveFcmToken']);
 *
 * Yeh ek hi controller hai — role check nahi karta,
 * bas user_id se notifications filter karta hai.
 */

class NotificationController extends Controller
{
    // ─────────────────────────────────────────────────────────────
    // 1. LIST  —  GET /manager|owner|vendor/notifications
    //
    // Params (query string):
    //   user_id   (required)
    //   page      (optional, default 1)
    //   per_page  (optional, default 20)
    //   unread    (optional, 1 = sirf unread)
    // ─────────────────────────────────────────────────────────────
    public function getList(Request $request)
    {
        $userId = $request->user_id;

        if (!$userId) {
            return response()->json([
                'status'  => false,
                'message' => 'user_id required'
            ], 400);
        }

        $perPage = (int) ($request->per_page ?? 20);
        $page    = (int) ($request->page ?? 1);
        $offset  = ($page - 1) * $perPage;

        $query = DB::table('notifications')
            ->where('user_id', $userId);

        // Sirf unread filter
        if ($request->unread == '1') {
            $query->where('is_read', 0);
        }

        $total       = $query->count();
        $unreadCount = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->count();

        $notifications = $query
            ->orderBy('created_at', 'desc')
            ->offset($offset)
            ->limit($perPage)
            ->get()
            ->map(function ($item) {
                return [
                    'id'         => $item->id,
                    'title'      => $item->title,
                    'message'    => $item->message,
                    'type'       => $item->type,
                    'is_read'    => (bool) $item->is_read,
                    'created_at' => $item->created_at,
                ];
            });

        return response()->json([
            'status'       => true,
            'unread_count' => $unreadCount,
            'total'        => $total,
            'page'         => $page,
            'per_page'     => $perPage,
            'data'         => $notifications,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 2. UNREAD COUNT  —  GET /manager|owner|vendor/notifications/unread-count
    //
    // Flutter badge ke liye — polling se call karo (har 15 sec)
    //
    // Params:
    //   user_id (required)
    // ─────────────────────────────────────────────────────────────
    public function unreadCount(Request $request)
    {
        $userId = $request->user_id;

        if (!$userId) {
            return response()->json(['status' => false, 'message' => 'user_id required'], 400);
        }

        $count = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->count();

        return response()->json([
            'status'       => true,
            'unread_count' => $count,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 3. MARK READ  —  POST /manager|owner|vendor/notifications/read
    //
    // Body (JSON ya form):
    //   user_id          (required)
    //   notification_ids (optional array) — agar nahi diya to SARI read ho jayen
    // ─────────────────────────────────────────────────────────────
    public function markRead(Request $request)
    {
        $userId = $request->user_id;

        if (!$userId) {
            return response()->json(['status' => false, 'message' => 'user_id required'], 400);
        }

        $ids = $request->notification_ids; // array ya null

        $query = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0);

        if (!empty($ids) && is_array($ids)) {
            $query->whereIn('id', $ids);
        }

        $updated = $query->update([
            'is_read'    => 1,
            'updated_at' => now(),
        ]);

        // Remaining unread count wapas bhejo
        $remaining = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->count();

        return response()->json([
            'status'              => true,
            'message'             => 'Marked as read',
            'updated_count'       => $updated,
            'remaining_unread'    => $remaining,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 4. DELETE ONE  —  POST /manager|owner|vendor/notifications/delete
    //
    // Body:
    //   user_id         (required)
    //   notification_id (required)
    // ─────────────────────────────────────────────────────────────
    public function deleteOne(Request $request)
    {
        $userId = $request->user_id;
        $notifId = $request->notification_id;

        if (!$userId || !$notifId) {
            return response()->json(['status' => false, 'message' => 'user_id and notification_id required'], 400);
        }

        $deleted = DB::table('notifications')
            ->where('id', $notifId)
            ->where('user_id', $userId)   // security — apni hi delete kar sake
            ->delete();

        if (!$deleted) {
            return response()->json(['status' => false, 'message' => 'Notification not found'], 404);
        }

        $remaining = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->count();

        return response()->json([
            'status'           => true,
            'message'          => 'Deleted',
            'remaining_unread' => $remaining,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 5. SAVE FCM TOKEN  —  POST /save_fcm_token
    // ─────────────────────────────────────────────────────────────
    public function saveFcmToken(Request $request)
    {
        $request->validate([
            'user_id' => 'required',
            'fcm_token' => 'required'
        ]);

        // Add column dynamically if it doesn't exist
        if (!\Illuminate\Support\Facades\Schema::hasColumn('users', 'fcm_token')) {
            \Illuminate\Support\Facades\Schema::table('users', function ($table) {
                $table->text('fcm_token')->nullable();
            });
        }

        // User table mein token update karo
        DB::table('users')->where('id', $request->user_id)
            ->update(['fcm_token' => $request->fcm_token]);

        return response()->json([
            'status' => true,
            'message' => 'FCM Token saved successfully'
        ]);
    }
}
