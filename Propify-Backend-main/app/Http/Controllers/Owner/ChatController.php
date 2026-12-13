<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ChatController extends Controller
{
    public function getConversations(Request $request)
    {
        $owner_id = $request->owner_id;

        if (!$owner_id) {
            return response()->json([
                'status' => false,
                'message' => 'owner_id is required'
            ]);
        }

        // 🔥 STEP 1: Owner ki properties
        $propertyIds = DB::table('properties')
            ->where('owner_id', $owner_id)
            ->pluck('id');

        // 🔥 STEP 2: Managers (accepted only)
        $managers = DB::table('property_manager_assignments')
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'accepted')
            ->distinct()
            ->pluck('manager_id');

        $data = [];

        foreach ($managers as $managerId) {
            if ($managerId == $owner_id) continue;

            // 🔥 User info
            $user = DB::table('users')->where('id', $managerId)->first();

            if (!$user) continue;

            // 🔥 Last message
            $lastMessage = DB::table('messages')
                ->where(function ($q) use ($owner_id, $managerId) {
                    $q->where('sender_id', $owner_id)
                      ->where('receiver_id', $managerId);
                })
                ->orWhere(function ($q) use ($owner_id, $managerId) {
                    $q->where('sender_id', $managerId)
                      ->where('receiver_id', $owner_id);
                })
                ->orderBy('created_at', 'desc')
                ->first();

            // 🔥 Unread count
            $unreadCount = DB::table('messages')
                ->where('sender_id', $managerId)
                ->where('receiver_id', $owner_id)
                ->where('is_read', 0)
                ->count();

            // 🔥 Property Title
            $propertyAssignment = DB::table('property_manager_assignments')
                ->join('properties', 'property_manager_assignments.property_id', '=', 'properties.id')
                ->where('properties.owner_id', $owner_id)
                ->where('property_manager_assignments.manager_id', $managerId)
                ->where('property_manager_assignments.status', 'accepted')
                ->select('properties.title')
                ->first();

            $propertyTitle = $propertyAssignment ? $propertyAssignment->title : '';

            $data[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'photo' => $user->profile_photo,
                'last_message' => $lastMessage->message ?? '',
                'last_message_time' => $lastMessage->created_at ?? '',
                'unread_count' => $unreadCount,
                'property_title' => $propertyTitle
            ];
        }

        return response()->json([
            'status' => true,
            'data' => $data
        ]);
    }
    
    public function loadChatThread(Request $request)
    {
        // ✅ validation
        $validator = Validator::make($request->all(), [
            'owner_id'  => 'required|integer|exists:users,id',
            'sender_id' => 'required|integer|exists:users,id',
            'page'      => 'nullable|integer|min:1'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $owner_id  = $request->owner_id;   // logged-in user
        $sender_id = $request->sender_id;  // jis se chat ho rahi hai
        $page      = $request->page ?? 1;

        $limit  = 20;
        $offset = ($page - 1) * $limit;

        // ✅ conversation user (sender_id = other user)
        $user = DB::table('users')
            ->where('id', $sender_id)
            ->select('id', 'name', 'profile_photo')
            ->first();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }

        // ✅ messages fetch (both directions)
        $messages = DB::table('messages')
            ->where(function ($q) use ($owner_id, $sender_id) {
                $q->where('sender_id', $owner_id)
                  ->where('receiver_id', $sender_id);
            })
            ->orWhere(function ($q) use ($owner_id, $sender_id) {
                $q->where('sender_id', $sender_id)
                  ->where('receiver_id', $owner_id);
            })
            ->orderBy('created_at', 'DESC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        // ✅ format response
        $formattedMessages = $messages->map(function ($msg) use ($owner_id) {
            return [
                'id' => $msg->id,
                'sender_id' => $msg->sender_id,
                'receiver_id' => $msg->receiver_id,
                'message' => $msg->message,
                'created_at' => $msg->created_at,
                'is_read' => $msg->is_read,
                'is_mine' => $msg->sender_id == $owner_id,
            ];
        })->values();

        return response()->json([
            'conversation_with' => [
                'id' => $user->id,
                'name' => $user->name,
                'photo' => $user->profile_photo
                    ? url($user->profile_photo)
                    : null,
            ],
            'data' => $formattedMessages
        ]);
    }
    
    // send message wali api function
    public function sendMessage(Request $request)
    {
        // ✅ validation
        $validator = Validator::make($request->all(), [
            'sender_id'   => 'required|integer|exists:users,id',
            'receiver_id' => 'required|integer|exists:users,id',
            'message'     => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $sender_id   = $request->sender_id;
        $receiver_id = $request->receiver_id;
        $messageText = $request->message;

        // 🔥 Sender (Message bhejne wale) ka naam database se nikalen
        $sender = DB::table('users')->where('id', $sender_id)->select('name')->first();
        $senderName = $sender ? $sender->name : 'Message';
        
        // 🔥 WhatsApp jesa Notification Title (Sirf Naam)
        $notificationTitle = $senderName;

        // ✅ insert message
        $messageId = DB::table('messages')->insertGetId([
            'sender_id'   => $sender_id,
            'receiver_id' => $receiver_id,
            'message'     => $messageText,
            'is_read'     => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // ✅ get inserted message
        $message = DB::table('messages')->where('id', $messageId)->first();

        // ✅ insert notification (receiver ko)
        DB::table('notifications')->insert([
            'user_id'    => $receiver_id,
            'title'      => $notificationTitle, // Yahan ab "Ali" waghera aayega
            'message'    => $messageText,       // Yahan asal message "Hello" aayega
            'type'       => 'chat_message',
            'is_read'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 🔥 Send Push Notification (FCM) 
        \App\Helpers\FcmHelper::notifyUser($receiver_id, $notificationTitle, $messageText, 'chat_message');

        // ✅ response format
        return response()->json([
            'status' => 'success',
            'message' => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'receiver_id' => $message->receiver_id,
                'message' => $message->message,
                'created_at' => $message->created_at,
                'is_read' => $message->is_read,
                'is_mine' => true
            ]
        ]);
    } 

    // read as mark auto
    public function autoReadMessages(Request $request)
    {
        // ✅ validation
        $validator = Validator::make($request->all(), [
            'owner_id'  => 'required|integer|exists:users,id',
            'sender_id' => 'required|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $owner_id  = $request->owner_id;   // login user
        $sender_id = $request->sender_id;  // jis ki chat open hui

        // ✅ sirf unread messages update karo
        $updatedCount = DB::table('messages')
            ->where('sender_id', $sender_id)     // jis ne bheja
            ->where('receiver_id', $owner_id)    // jis ne receive kiya
            ->where('is_read', 0)                // sirf unread
            ->update(['is_read' => 1]);

        $sender = DB::table('users')->where('id', $sender_id)->first();
        if ($sender) {
            DB::table('notifications')
                ->where('user_id', $owner_id)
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
            'status' => 'success',
            'marked_read' => $updatedCount
        ]);
    }
}
