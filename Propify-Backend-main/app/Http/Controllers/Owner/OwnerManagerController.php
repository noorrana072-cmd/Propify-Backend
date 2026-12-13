<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerManagerController extends Controller
{

    // =========================
    // ASSIGN EXTERNAL MANAGER
    // =========================

    public function assignManager(Request $request)
{
    // ======================
    // VALIDATION
    // ======================
    $validator = Validator::make($request->all(), [
        'property_id' => 'required|integer|exists:properties,id',
        'manager_id'  => 'required|integer|exists:users,id',
        'owner_id'    => 'nullable|integer'  // ✅ NEW: owner_id bhejna
    ]);
    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'errors' => $validator->errors()
        ]);
    }
    try {
        // ======================
        // CHECK ACTIVE MANAGER
        // ======================
        $check = DB::select("
            SELECT id 
            FROM property_manager_assignments
            WHERE property_id = ?
            AND status = 'accepted'
            LIMIT 1
        ", [$request->property_id]);
        if ($check) {
            return response()->json([
                "status"  => false,
                "message" => "Property already has an active manager"
            ]);
        }
        // ======================
        // ✅ SELF-MANAGE CHECK
        // ======================
        $isSelfManage = ($request->manager_id == $request->owner_id);
        // ======================
        // INSERT ASSIGNMENT
        // ======================
        DB::insert("
            INSERT INTO property_manager_assignments
            (property_id, manager_id, assigned_by, status, assigned_at)
            VALUES (?,?,?,?,NOW())
        ", [
            $request->property_id,
            $request->manager_id,
            $request->owner_id ?? 1,
            $isSelfManage ? 'accepted' : 'pending'  // ✅ Self-manage = auto accept
        ]);

        if (!$isSelfManage) {
            $propTitle = DB::table('properties')->where('id', $request->property_id)->value('title') ?? 'Property';
            $ownerName = DB::table('users')->where('id', $request->owner_id)->value('name') ?? 'Owner';
            DB::insert("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at, updated_at)
                VALUES (?, ?, ?, 'property', 0, NOW(), NOW())
            ", [
                $request->manager_id,
                "New Property Assigned",
                "Owner {$ownerName} has assigned you to manage '{$propTitle}'. Please accept or decline.",
            ]);
            \App\Helpers\FcmHelper::notifyUser($request->manager_id, "New Property Assigned", "Owner {$ownerName} has assigned you to manage '{$propTitle}'.", "property");
        }

        return response()->json([
            "status"       => true,  // ✅ FIX: was "success", should be true
            "message"      => $isSelfManage 
                ? "Self-management activated" 
                : "Manager assignment request sent",
            "self_managed"  => $isSelfManage
        ]);
    } catch (\Exception $e) {
        return response()->json([
            "status"  => false,
            "message" => "Error assigning manager",
            "error"   => $e->getMessage()
        ]);
    }
}



    // =========================
    // SELF MANAGE PROPERTY
    // =========================

    public function selfManageProperty(Request $request)
    {

        // ======================
        // VALIDATION
        // ======================

        $validator = Validator::make($request->all(), [

            'owner_id' => 'required|integer|exists:users,id',
            'property_id' => 'required|integer|exists:properties,id'

        ]);

        if ($validator->fails()) {

            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ]);
        }

        try {

            // ======================
            // UPDATE PROPERTY
            // ======================

            DB::table('properties')
                ->where('id', $request->property_id)
                ->update([
                    'manager_id' => $request->owner_id
                ]);

            // ======================
            // UPDATE USER
            // ======================

            DB::table('users')
                ->where('id', $request->owner_id)
                ->update([
                    'is_self_managed' => 1
                ]);

            return response()->json([
                'status' => true,
                'message' => 'Property is now self managed'
            ]);

        } catch (\Exception $e) {

            return response()->json([
                'status' => false,
                'message' => 'Error in self manage',
                'error' => $e->getMessage()
            ]);

        }

    }

}