<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerSendReminderController extends Controller
{
    public function sendReminder(Request $request)
    {
        try {

            // ✅ Validation (proper error message ke sath)
            $validated = $request->validate([
                'renter_id' => 'required|exists:users,id',
                'lease_id'  => 'required|exists:leases,id',
                'manager_id'=> 'required|exists:users,id'
            ]);

            // 🔔 Insert notification
            DB::table('notifications')->insert([
                'user_id'    => $validated['renter_id'],
                'title'      => 'Reminder: Please pay your rent',
                'type'       => 'rent_reminder',
                'is_read'    => 0,
                'created_at' => now()
            ]);

            \App\Helpers\FcmHelper::notifyUser(
                $validated['renter_id'], 
                'Reminder: Please pay your rent', 
                'Reminder: Please pay your rent', 
                'rent_reminder'
            );


            return response()->json([
                "status"  => true,
                "message" => "Reminder sent successfully"
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {

            // ❗ Validation error (jab body empty ho)
            return response()->json([
                "status"  => false,
                "message" => "Validation error",
                "errors"  => $e->errors()
            ], 422);

        } catch (\Exception $e) {

            return response()->json([
                "status"  => false,
                "message" => "Error sending reminder",
                "error"   => $e->getMessage()
            ], 500);
        }
    }
}