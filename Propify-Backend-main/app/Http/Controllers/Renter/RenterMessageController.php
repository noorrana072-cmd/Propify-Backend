<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RenterMessageController extends Controller
{
    public function chatList(Request $request)
{
    $renter_id = $request->renter_id;

    if (!$renter_id) {
        return response()->json([
            "message" => "renter_id is required"
        ], 400);
    }

    // ✅ 1. Get manager IDs from Active Lease
    $manager_ids = [];

    $lease = DB::table('leases')
        ->where('renter_id', $renter_id)
        ->where('status', 'active')
        ->first();

    if ($lease && $lease->manager_id) {
        $manager_ids[] = $lease->manager_id;
    }

    // ✅ 2. Get manager IDs from Applications
    $applications = DB::table('rental_applications as ra')
        ->join('properties as p', 'p.id', '=', 'ra.property_id')
        ->where('ra.renter_id', $renter_id)
        ->whereIn('ra.status', ['approved', 'pending'])
        ->select('p.manager_id', 'p.owner_id')
        ->get();

    foreach ($applications as $app) {
        if ($app->manager_id) $manager_ids[] = $app->manager_id;
        elseif ($app->owner_id) $manager_ids[] = $app->owner_id;
    }

    // ✅ 3. Get manager IDs directly from messages table (if chat started without application)
    $sent_to = DB::table('messages')->where('sender_id', $renter_id)->pluck('receiver_id')->toArray();
    $received_from = DB::table('messages')->where('receiver_id', $renter_id)->pluck('sender_id')->toArray();

    $manager_ids = array_merge($manager_ids, $sent_to, $received_from);
    $manager_ids = array_unique($manager_ids);

    // Remove self if exists
    $manager_ids = array_filter($manager_ids, function($id) use ($renter_id) {
        return $id != $renter_id;
    });

    $managers_list = [];

    foreach ($manager_ids as $m_id) {
        $manager = DB::table('users')->where('id', $m_id)->first();
        if (!$manager) continue;

        // Last message
        $lastMessage = DB::table('messages')
            ->where(function ($q) use ($renter_id, $m_id) {
                $q->where('sender_id', $renter_id)
                  ->where('receiver_id', $m_id);
            })
            ->orWhere(function ($q) use ($renter_id, $m_id) {
                $q->where('sender_id', $m_id)
                  ->where('receiver_id', $renter_id);
            })
            ->orderBy('created_at', 'desc')
            ->first();

        // Unread count
        $unreadCount = DB::table('messages')
            ->where('sender_id', $m_id)
            ->where('receiver_id', $renter_id)
            ->where('is_read', 0)
            ->count();

        $managers_list[] = [
            "user_id" => $manager->id,
            "name" => $manager->name,
            "role" => $manager->role,
            "photo" => $manager->profile_photo,
            "last_message" => $lastMessage->message ?? null,
            "last_message_time" => $lastMessage->created_at ?? null,
            "unread_count" => $unreadCount
        ];
    }

    // Sort by last message time (descending)
    usort($managers_list, function($a, $b) {
        $timeA = !empty($a['last_message_time']) ? strtotime($a['last_message_time']) : 0;
        $timeB = !empty($b['last_message_time']) ? strtotime($b['last_message_time']) : 0;
        
        $timeA = $timeA === false ? 0 : $timeA;
        $timeB = $timeB === false ? 0 : $timeB;
        
        return $timeB <=> $timeA;
    });

    // ✅ 🔥 SYSTEM MESSAGES (REAL FROM notifications TABLE)
    $systemMessages = DB::table('notifications')
        ->where('user_id', $renter_id)
        ->orderBy('created_at', 'desc')
        ->limit(10)
        ->get()
        ->map(function ($item) {
            return [
                "id" => $item->id,
                "title" => $item->title,
                "message" => $item->message,
                "type" => $item->type,
                "created_at" => $item->created_at
            ];
        });

    // ✅ Final Response
    return response()->json([
        "managers" => $managers_list,
        "system_messages" => $systemMessages
    ]);
}

public function renter_chatThread(Request $request)
{
    // ✅ renter_id
    $renter_id = $request->renter_id;

    // ✅ sender_id (manager id)
    $sender_id = $request->sender_id;

    // ❌ validation
    if (!$renter_id || !$sender_id) {
        return response()->json([
            "message" => "renter_id and sender_id are required"
        ], 400);
    }

    if ($renter_id == $sender_id) {
        return response()->json([
            "message" => "You cannot chat with yourself"
        ], 400);
    }
    
    // ✅ Manager details
    $manager = DB::table('users')
        ->where('id', $sender_id)
        ->first();

    if (!$manager) {
        return response()->json([
            "message" => "User not found"
        ], 404);
    }

    // ✅ Messages (2-way chat)
    $messages = DB::table('messages')
        ->where(function ($q) use ($renter_id, $sender_id) {
            $q->where('sender_id', $renter_id)
              ->where('receiver_id', $sender_id);
        })
        ->orWhere(function ($q) use ($renter_id, $sender_id) {
            $q->where('sender_id', $sender_id)
              ->where('receiver_id', $renter_id);
        })
        ->orderBy('created_at', 'asc')
        ->get()
        ->map(function ($msg) use ($renter_id) {
            return [
                "id" => $msg->id,
                "sender_id" => $msg->sender_id,
                "receiver_id" => $msg->receiver_id,
                "message" => $msg->message,
                "created_at" => $msg->created_at,
                "is_read" => $msg->is_read,
                "is_mine" => $msg->sender_id == $renter_id
            ];
        });

    // ✅ Mark messages as read
    DB::table('messages')
        ->where('sender_id', $sender_id)
        ->where('receiver_id', $renter_id)
        ->where('is_read', 0)
        ->update(['is_read' => 1]);

    // ✅ Mark notifications as read
    DB::table('notifications')
        ->where('user_id', $renter_id)
        ->where('type', 'chat_message')
        ->where(function($q) use ($manager) {
            $q->where('title', $manager->name)
              ->orWhere('title', 'New Message')
              ->orWhere('title', 'Message');
        })
        ->where('is_read', 0)
        ->update([
            'is_read' => 1,
            'updated_at' => now()
        ]);

    // ✅ Final Response
    return response()->json([
        "conversation_with" => [
            "id" => $manager->id,
            "name" => $manager->name,
            "photo" => $manager->profile_photo
        ],
        "data" => $messages
    ]);
} 

// send button msg
public function renter_sendMessage(Request $request)
{
    // ✅ renter_id (sender)
    $sender_id = $request->renter_id;

    // ✅ receiver (manager)
    $receiver_id = $request->receiver_id;

    $message = $request->message;

    // ❌ validation
    if (!$sender_id || !$receiver_id || !$message) {
        return response()->json([
            "message" => "renter_id, receiver_id and message are required"
        ], 400);
    }

    if ($sender_id == $receiver_id) {
        return response()->json([
            "message" => "You cannot send messages to yourself"
        ], 400);
    }

    // ✅ check lease OR application (security)
    $lease = DB::table('leases')
        ->where('renter_id', $sender_id)
        ->where('manager_id', $receiver_id)
        ->where('status', 'active')
        ->first();

    if (!$lease) {
        // Check if there's an application for a property managed/owned by this receiver
        $app = DB::table('rental_applications as ra')
            ->join('properties as p', 'p.id', '=', 'ra.property_id')
            ->where('ra.renter_id', $sender_id)
            ->where(function($q) use ($receiver_id) {
                $q->where('p.manager_id', $receiver_id)
                  ->orWhere('p.owner_id', $receiver_id);
            })
            ->whereIn('ra.status', ['pending', 'approved'])
            ->first();
            
        if (!$app) {
            return response()->json([
                "message" => "You are not assigned to this manager/owner"
            ], 403);
        }
    }

    // ✅ insert message
    $message_id = DB::table('messages')->insertGetId([
        'sender_id' => $sender_id,
        'receiver_id' => $receiver_id,
        'message' => $message,
        'is_read' => 0,
        'created_at' => now()
    ]);

    // ✅ insert notification for manager
    DB::table('notifications')->insert([
        'user_id' => $receiver_id,
        'title' => 'New Message',
        'message' => $message,
        'type' => 'chat_message',
        'is_read' => 0,
        'created_at' => now()
    ]);

    // ✅ get inserted message
    $newMessage = DB::table('messages')->where('id', $message_id)->first();

    // ✅ response
    return response()->json([
        "message" => "Message sent successfully",
        "data" => [
            "id" => $newMessage->id,
            "sender_id" => $newMessage->sender_id,
            "receiver_id" => $newMessage->receiver_id,
            "message" => $newMessage->message,
            "created_at" => $newMessage->created_at,
            "is_read" => $newMessage->is_read
        ]
    ]);
}  

// auto msg read as a mark

public function renter_markAsRead(Request $request)
{
    // ✅ renter (current user)
    $renter_id = $request->renter_id;

    // ✅ sender (manager)
    $sender_id = $request->sender_id;

    // ❌ validation
    if (!$renter_id || !$sender_id) {
        return response()->json([
            "message" => "renter_id and sender_id are required"
        ], 400);
    }

    // ✅ Update unread messages → read
    $updated = DB::table('messages')
        ->where('sender_id', $sender_id)   // manager ne bheje
        ->where('receiver_id', $renter_id) // renter ne receive kiye
        ->where('is_read', 0)
        ->update([
            'is_read' => 1,
            'updated_at' => now()
        ]);

    $sender = DB::table('users')->where('id', $sender_id)->first();
    if ($sender) {
        DB::table('notifications')
            ->where('user_id', $renter_id)
            ->where('type', 'chat_message')
            ->where(function($q) use ($sender) {
                $q->where('title', $sender->name)
                  ->orWhere('title', 'New Message')
                  ->orWhere('title', 'Message');
            })
            ->where('is_read', 0)
            ->update([
                'is_read' => 1,
                'updated_at' => now()
            ]);
    }

    return response()->json([
        "message" => "Messages marked as read",
        "updated_count" => $updated
    ]);
}
}