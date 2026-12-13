<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManagerChatController extends Controller
{
    // 📥 Manager ki conversations list (Owner aur Renter dono ke saath)
    public function getConversations(Request $request)
    {
        $manager_id = $request->manager_id;

        if (!$manager_id) {
            return response()->json([
                'status' => false,
                'message' => 'manager_id is required'
            ]);
        }

        // 🔥 STEP 1: Owners dhoondo (jis ke under manager assigned hai)
        $ownerIds = DB::table('property_manager_assignments')
            ->where('manager_id', $manager_id)
            ->where('status', 'accepted')
            ->distinct()
            ->pluck('assigned_by')
            ->toArray();

        // 🔥 STEP 2: Renters dhoondo (jo is manager ki properties par hain)
        $renterIds = DB::table('leases')
            ->where('manager_id', $manager_id)
            ->where('status', 'active')
            ->distinct()
            ->pluck('renter_id')
            ->toArray();

        // 🔥 STEP 3: Combine all unique IDs
        $allUserIds = array_unique(array_merge($ownerIds, $renterIds));

        // 🔥 STEP 4: Exclude manager's own ID
        $allUserIds = array_filter($allUserIds, function($id) use ($manager_id) {
            return $id != $manager_id;
        });

        if (empty($allUserIds)) {
            return response()->json(['status' => true, 'data' => []]);
        }

        // 🔥 STEP 5: Optimized User Fetching
        $users = DB::table('users')
            ->whereIn('id', $allUserIds)
            ->get();

        $data = [];

        foreach ($users as $user) {
            $userId = $user->id;

            // 🔥 Last message - Optimized (Limit 1 per user)
            $lastMessage = DB::table('messages')
                ->where(function ($q) use ($manager_id, $userId) {
                    $q->where('sender_id', $manager_id)->where('receiver_id', $userId);
                })
                ->orWhere(function ($q) use ($manager_id, $userId) {
                    $q->where('sender_id', $userId)->where('receiver_id', $manager_id);
                })
                ->orderBy('created_at', 'desc')
                ->first();

            // 🔥 Unread count
            $unreadCount = DB::table('messages')
                ->where('sender_id', $userId)
                ->where('receiver_id', $manager_id)
                ->where('is_read', 0)
                ->count();

            // 🔥 Property Title Logic
            $propertyTitle = '';
            if ($user->role === 'renter') {
                $lease = DB::table('leases')
                    ->join('properties', 'leases.property_id', '=', 'properties.id')
                    ->where('leases.renter_id', $userId)
                    ->where('leases.manager_id', $manager_id)
                    ->where('leases.status', 'active')
                    ->select('properties.title')
                    ->first();
                if ($lease) {
                    $propertyTitle = $lease->title;
                }
            } else if ($user->role === 'owner') {
                $assignment = DB::table('property_manager_assignments')
                    ->join('properties', 'property_manager_assignments.property_id', '=', 'properties.id')
                    ->where('properties.owner_id', $userId)
                    ->where('property_manager_assignments.manager_id', $manager_id)
                    ->where('property_manager_assignments.status', 'accepted')
                    ->select('properties.title')
                    ->first();
                if ($assignment) {
                    $propertyTitle = $assignment->title;
                }
            }

            $data[] = [
                'user_id'           => $user->id,
                'name'              => $user->name,
                'role'              => $user->role,
                'photo'             => $user->profile_photo,
                'last_message'      => $lastMessage->message ?? '',
                'last_message_time' => $lastMessage->created_at ?? '',
                'unread_count'      => $unreadCount,
                'property_title'    => $propertyTitle
            ];
        }

        return response()->json([
            'status' => true,
            'data'   => $data
        ]);
    }

    // 📥 Chat thread load karo (Manager aur Owner ke beech)
    public function loadChatThread(Request $request)
    {
        // ✅ Validation
        $validator = Validator::make($request->all(), [
            'manager_id' => 'required|integer|exists:users,id',
            'owner_id'   => 'required|integer|exists:users,id',
            'page'       => 'nullable|integer|min:1'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $manager_id = $request->manager_id; // logged-in manager
        $owner_id   = $request->owner_id;   // jis owner se chat ho rahi hai
        $page       = $request->page ?? 1;

        $limit  = 20;
        $offset = ($page - 1) * $limit;

        // ✅ Owner info
        $user = DB::table('users')
            ->where('id', $owner_id)
            ->select('id', 'name', 'profile_photo')
            ->first();

        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Owner not found'
            ], 404);
        }

        // ✅ Messages fetch (dono directions)
        $messages = DB::table('messages')
            ->where(function ($q) use ($manager_id, $owner_id) {
                $q->where('sender_id', $manager_id)
                  ->where('receiver_id', $owner_id);
            })
            ->orWhere(function ($q) use ($manager_id, $owner_id) {
                $q->where('sender_id', $owner_id)
                  ->where('receiver_id', $manager_id);
            })
            ->orderBy('created_at', 'DESC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        // ✅ Format response
        $formattedMessages = $messages->map(function ($msg) use ($manager_id) {
            return [
                'id'          => $msg->id,
                'sender_id'   => $msg->sender_id,
                'receiver_id' => $msg->receiver_id,
                'message'     => $msg->message,
                'created_at'  => $msg->created_at,
                'is_read'     => $msg->is_read,
                'is_mine'     => $msg->sender_id == $manager_id,
            ];
        })->values();

        return response()->json([
            'conversation_with' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'photo' => $user->profile_photo
                    ? url($user->profile_photo)
                    : null,
            ],
            'data' => $formattedMessages
        ]);
    }

    // 📤 Message bhejo (Manager → Owner/Renter)
    public function sendMessage(Request $request)
    {
        // ✅ Validation
        $validator = Validator::make($request->all(), [
            'sender_id'   => 'required|integer|exists:users,id',
            'receiver_id' => 'required|integer|exists:users,id',
            'message'     => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $sender_id   = $request->sender_id;   // manager_id
        $receiver_id = $request->receiver_id; // owner_id
        $messageText = $request->message;

        // 🔥 Sender (Message bhejne wale) ka naam database se nikalen
        $sender = DB::table('users')->where('id', $sender_id)->select('name')->first();
        $senderName = $sender ? $sender->name : 'Message';
        
        // 🔥 WhatsApp jesa Notification Title (Sirf Naam)
        $notificationTitle = $senderName;

        // ✅ Message insert karo
        $messageId = DB::table('messages')->insertGetId([
            'sender_id'   => $sender_id,
            'receiver_id' => $receiver_id,
            'message'     => $messageText,
            'is_read'     => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // ✅ Inserted message wapas lo
        $message = DB::table('messages')->where('id', $messageId)->first();

        // ✅ Notification owner ko bhejo
        DB::table('notifications')->insert([
            'user_id'    => $receiver_id,
            'title'      => $notificationTitle, // Yahan "Ahmad" (Manager) aayega
            'message'    => $messageText,
            'type'       => 'chat_message',
            'is_read'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 🔥 Send Push Notification
        \App\Helpers\FcmHelper::notifyUser($receiver_id, $notificationTitle, $messageText, 'chat_message');

        // ✅ Response
        return response()->json([
            'status' => 'success',
            'message' => [
                'id'          => $message->id,
                'sender_id'   => $message->sender_id,
                'receiver_id' => $message->receiver_id,
                'message'     => $message->message,
                'created_at'  => $message->created_at,
                'is_read'     => $message->is_read,
                'is_mine'     => true
            ]
        ]);
    }

    // ✅ Messages auto read mark karo (jab manager chat open kare)
    public function autoReadMessages(Request $request)
    {
        $manager_id    = $request->manager_id;
        // owner ya renter dono support karta hai
        $other_user_id = $request->other_user_id
                      ?? $request->owner_id
                      ?? $request->renter_id;

        if (!$manager_id || !$other_user_id) {
            return response()->json([
                'status'  => false,
                'message' => 'manager_id aur other_user_id required'
            ], 400);
        }

        $updatedCount = DB::table('messages')
            ->where('sender_id', $other_user_id)
            ->where('receiver_id', $manager_id)
            ->where('is_read', 0)
            ->update([
                'is_read'    => 1,
                'updated_at' => now(),
            ]);

        $sender = DB::table('users')->where('id', $other_user_id)->first();
        if ($sender) {
            DB::table('notifications')
                ->where('user_id', $manager_id)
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
            'status'      => 'success',
            'marked_read' => $updatedCount
        ]);
    }
}
