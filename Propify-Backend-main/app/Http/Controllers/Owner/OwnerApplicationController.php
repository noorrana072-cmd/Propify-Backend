<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerApplicationController extends Controller
{

    public function getApplications(Request $request)
    {

        // ======================
        // VALIDATION
        // ======================

        $validator = Validator::make($request->all(), [
            'owner_id' => 'required|integer|exists:users,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ]);
        }

        try {

            $status = $request->status;

            // ======================
            // QUERY
            // ======================

        $query = "
            SELECT 
            ra.id,
            ra.property_id,
            ra.renter_id,
            ra.full_name,
            ra.status,
            ra.bid_amount,
            ra.bid_reason,
            ra.bid_status,
            ra.counter_offer_amount,
            ra.created_at,

            p.title as property_title,

            u.name as renter_name,
            u.profile_photo as renter_photo,
            u.phone as renter_phone,
            u.email as renter_email,
            ra.cnic as renter_cnic,
            ra.phone as renter_contact_phone

            FROM rental_applications ra

            JOIN properties p ON p.id = ra.property_id
            JOIN users u ON u.id = ra.renter_id

            WHERE (p.owner_id = ? OR p.manager_id = ?)
        ";

        $params = [$request->owner_id, $request->owner_id];

        // ======================
        // PROPERTY FILTER
        // ======================
        if ($request->property_id) {
            $query .= " AND ra.property_id = ?";
            $params[] = $request->property_id;
        }

        // ======================
        // STATUS FILTER
        // ======================

        if ($status) {
                $query .= " AND ra.status = ?";
                $params[] = $status;
            }

            $query .= " ORDER BY ra.id DESC";

            $applications = DB::select($query, $params);

            return response()->json([
                "status" => true,
                "data" => $applications
            ]);

        } catch (\Exception $e) {

            return response()->json([
                "status" => false,
                "message" => "Error fetching applications",
                "error" => $e->getMessage()
            ]);

        }

    }



public function approveApplication(Request $request)
{

    // ======================
    // VALIDATION
    // ======================

    $validator = Validator::make($request->all(), [

        'application_id' => 'required|integer|exists:rental_applications,id'

    ]);

    if ($validator->fails()) {

        return response()->json([
            'status' => false,
            'errors' => $validator->errors()
        ]);
    }

    try {

        // ======================
        // UPDATE STATUS
        // ======================

        DB::update("
            UPDATE rental_applications
            SET status = 'approved',
                reviewed_at = NOW()
            WHERE id = ?
        ", [
            $request->application_id
        ]);

        $application = DB::selectOne("
            SELECT renter_id, property_id
            FROM rental_applications
            WHERE id = ?
        ", [$request->application_id]);

        if ($application) {
            $propTitle = DB::table('properties')->where('id', $application->property_id)->value('title') ?? 'Property';
            
            DB::insert("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at, updated_at)
                VALUES (?, ?, ?, 'application', 0, NOW(), NOW())
            ", [
                $application->renter_id,
                "Application Approved",
                "Your application for '{$propTitle}' has been approved!"
            ]);

            \App\Helpers\FcmHelper::notifyUser($application->renter_id, "Application Approved", "Your application for '{$propTitle}' has been approved!", "application");
        }

        return response()->json([
            "status" => true,
            "message" => "Application approved successfully"
        ]);

    } catch (\Exception $e) {

        return response()->json([
            "status" => false,
            "message" => "Error approving application",
            "error" => $e->getMessage()
        ]);

    }

}


public function rejectApplication(Request $request)
{

    // ======================
    // VALIDATION
    // ======================

    $validator = Validator::make($request->all(), [

        'application_id' => 'required|integer|exists:rental_applications,id',
        'reason' => 'nullable|string'

    ]);

    if ($validator->fails()) {

        return response()->json([
            'status' => false,
            'errors' => $validator->errors()
        ]);
    }

    try {

        // ======================
        // UPDATE STATUS
        // ======================

        DB::update("
            UPDATE rental_applications
            SET status = 'rejected',
                reviewed_at = NOW()
            WHERE id = ?
        ", [
            $request->application_id
        ]);


        // ======================
        // GET RENTER ID
        // ======================

        $application = DB::select("
            SELECT renter_id
            FROM rental_applications
            WHERE id = ?
        ", [$request->application_id]);

        $renter_id = $application[0]->renter_id;


        // ======================
        // INSERT NOTIFICATION
        // ======================

        $message = "Your application has been rejected";

        if ($request->reason) {
            $message .= " - Reason: ".$request->reason;
        }

        DB::insert("
            INSERT INTO notifications
            (user_id, title, message, type, is_read, created_at, updated_at)
            VALUES (?, ?, ?, 'application', 0, NOW(), NOW())
        ", [
            $renter_id,
            "Application Rejected",
            $message
        ]);

        \App\Helpers\FcmHelper::notifyUser($renter_id, "Application Rejected", $message, "application");


        return response()->json([
            "status" => true,
            "message" => "Application rejected successfully"
        ]);

    } catch (\Exception $e) {

        return response()->json([
            "status" => false,
            "message" => "Error rejecting application",
            "error" => $e->getMessage()
        ]);

    }

}

public function decideBid(Request $request) {
    
    $validator = Validator::make($request->all(), [
        'application_id' => 'required|integer|exists:rental_applications,id',
        'owner_id' => 'required|integer|exists:users,id',
        'decision' => 'required|in:accept,reject'
    ]);

    if ($validator->fails()) {
        return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
    }

    try {
        
        $app = DB::select("
            SELECT renter_id, bid_amount 
            FROM rental_applications 
            WHERE id = ?
        ", [$request->application_id])[0];

        if ($request->decision === 'accept') {
            
            // Accept bid
            DB::update("
                UPDATE rental_applications 
                SET bid_status = 'accepted',
                    status = 'approved'
                WHERE id = ?
            ", [$request->application_id]);

            // Notify renter
            DB::insert("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at, updated_at)
                VALUES (?, 'Bid Accepted', 'Your offer of Rs {$app->bid_amount} has been accepted!', 'application', 0, NOW(), NOW())
            ", [$app->renter_id]);

            \App\Helpers\FcmHelper::notifyUser($app->renter_id, "Bid Accepted", "Your offer of Rs {$app->bid_amount} has been accepted!", "application");

        } else {
            
            // Reject bid and reject application entirely
            DB::update("
                UPDATE rental_applications 
                SET bid_status = 'rejected',
                    status = 'rejected',
                    reviewed_at = NOW()
                WHERE id = ?
            ", [$request->application_id]);

            // Notify renter
            DB::insert("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at, updated_at)
                VALUES (?, 'Bid Rejected', 'Your offer was rejected. Original rent: Rs 50000', 'application', 0, NOW(), NOW())
            ", [$app->renter_id]);

            \App\Helpers\FcmHelper::notifyUser($app->renter_id, "Bid Rejected", "Your offer was rejected. Original rent: Rs 50000", "application");
        }

        return response()->json([
            'status' => true,
            'message' => 'Bid decision recorded',
            'bid_status' => $request->decision === 'accept' ? 'accepted' : 'rejected'
        ]);

    } catch (\Exception $e) {
        return response()->json(['status' => false, 'error' => $e->getMessage()], 500);
    }
}

public function counterOffer(Request $request) {
    
    $validator = Validator::make($request->all(), [
        'application_id' => 'required|integer|exists:rental_applications,id',
        'owner_id' => 'required|integer|exists:users,id',
        'counter_amount' => 'required|numeric|min:0'
    ]);

    if ($validator->fails()) {
        return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
    }

    try {
        
        $app = DB::select("
            SELECT renter_id, bid_amount 
            FROM rental_applications 
            WHERE id = ?
        ", [$request->application_id])[0];

        // Send counter offer
        DB::update("
            UPDATE rental_applications 
            SET bid_status = 'counter_pending',
                counter_offer_amount = ?
            WHERE id = ?
        ", [$request->counter_amount, $request->application_id]);

        // Notify renter
        DB::insert("
            INSERT INTO notifications (user_id, title, message, type, is_read, created_at, updated_at)
            VALUES (?, 'Counter Offer Received', 'Owner suggests Rs {$request->counter_amount}', 'application', 0, NOW(), NOW())
        ", [$app->renter_id]);

        \App\Helpers\FcmHelper::notifyUser($app->renter_id, "Counter Offer Received", "Owner suggests Rs {$request->counter_amount}", "application");

        return response()->json([
            'status' => true,
            'message' => 'Counter offer sent',
            'counter_amount' => $request->counter_amount,
            'bid_status' => 'counter_pending'
        ]);

    } catch (\Exception $e) {
        return response()->json(['status' => false, 'error' => $e->getMessage()], 500);
    }
}

}