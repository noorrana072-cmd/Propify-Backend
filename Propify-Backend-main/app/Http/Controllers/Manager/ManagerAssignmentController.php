<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManagerAssignmentController extends Controller
{
    public function acceptAssignment(Request $request)
    {
        /// 🔥 VALIDATION
        $validator = Validator::make($request->all(), [
            'assignment_id' => 'required|integer|exists:property_manager_assignments,id',
            'manager_id' => 'required|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                "status" => false,
                "errors" => $validator->errors()
            ]);
        }

        $assignment_id = $request->assignment_id;
        $manager_id = $request->manager_id;

        try {

            /// 🔍 FIND ASSIGNMENT
            $assignment = DB::table('property_manager_assignments')
                ->where('id', $assignment_id)
                ->where('manager_id', $manager_id)
                ->first();

            if (!$assignment) {
                return response()->json([
                    "status" => false,
                    "message" => "Assignment not found"
                ]);
            }

            /// ❌ ALREADY ACCEPTED
            if ($assignment->status == 'accepted') {
                return response()->json([
                    "status" => false,
                    "message" => "Already accepted"
                ]);
            }

            /// ✅ UPDATE
            DB::table('property_manager_assignments')
                ->where('id', $assignment_id)
                ->update([
                    'status' => 'accepted',
                    'accepted_at' => now()
                ]);

            /// 🔍 GET OWNER
            $property = DB::table('properties')
                ->where('id', $assignment->property_id)
                ->first();

            /// 🔔 NOTIFICATION
            DB::table('notifications')->insert([
                'user_id' => $property->owner_id,
                'title' => 'Manager Assignment Accepted',
                'type' => 'assignment_accepted',
                'is_read' => 0,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            \App\Helpers\FcmHelper::notifyUser(
                $property->owner_id, 
                'Manager Assignment Accepted', 
                'A manager has accepted the assignment.', 
                'assignment_accepted'
            );


            return response()->json([
                "status" => true,
                "message" => "Assignment accepted successfully"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "message" => "Error accepting assignment",
                "error" => $e->getMessage()
            ]);
        }
    }
    
    
    
    public function declineAssignment(Request $request)
{
    /// 🔥 VALIDATION
    $validator = Validator::make($request->all(), [
        'assignment_id' => 'required|integer|exists:property_manager_assignments,id',
        'manager_id' => 'required|integer|exists:users,id',
    ]);

    if ($validator->fails()) {
        return response()->json([
            "status" => false,
            "errors" => $validator->errors()
        ]);
    }

    $assignment_id = $request->assignment_id;
    $manager_id = $request->manager_id;

    try {

        /// 🔍 FIND ASSIGNMENT
        $assignment = DB::table('property_manager_assignments')
            ->where('id', $assignment_id)
            ->where('manager_id', $manager_id)
            ->first();

        if (!$assignment) {
            return response()->json([
                "status" => false,
                "message" => "Assignment not found"
            ]);
        }

        /// ❌ ALREADY DECLINED
        if ($assignment->status == 'declined') {
            return response()->json([
                "status" => false,
                "message" => "Already declined"
            ]);
        }

        /// ✅ UPDATE STATUS
        DB::table('property_manager_assignments')
            ->where('id', $assignment_id)
            ->update([
                'status' => 'declined'
            ]);

        /// 🔍 GET OWNER
        $property = DB::table('properties')
            ->where('id', $assignment->property_id)
            ->first();

        /// 🔔 INSERT NOTIFICATION
        DB::table('notifications')->insert([
            'user_id' => $property->owner_id,
            'title' => 'Manager Assignment Declined',
            'type' => 'assignment_declined',
            'is_read' => 0,
            'created_at' => now()
        ]);

        \App\Helpers\FcmHelper::notifyUser(
            $property->owner_id, 
            'Manager Assignment Declined', 
            'A manager has declined the assignment.', 
            'assignment_declined'
        );


        return response()->json([
            "status" => true,
            "message" => "Assignment declined successfully"
        ]);

    } catch (\Exception $e) {
        return response()->json([
            "status" => false,
            "message" => "Error declining assignment",
            "error" => $e->getMessage()
        ]);
    }
}
}