<?php



namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RenterApplicationController extends Controller
{

    public function applyProperty(Request $request)
    {

        // ======================
        // VALIDATION
        // ======================

        $validator = Validator::make($request->all(), [

            'property_id' => 'required|integer|exists:properties,id',
            'renter_id' => 'required|integer|exists:users,id',

            'full_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'cnic' => 'required|string|max:20',

            'occupation' => 'required|string|max:100',
            'monthly_income' => 'required|numeric',
            'employer' => 'nullable|string|max:150',

            'move_in_date' => 'required|date',
            'tenancy_duration' => 'required|string',
            'family_size' => 'required|string',

            'message' => 'required|string',
            'bid_amount' => 'nullable|numeric|min:0',
            'bid_reason' => 'nullable|string|max:500'

        ]);

        if ($validator->fails()) {

            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ]);
        }


        try {

            // ======================
            // CHECK IF PROPERTY IS RENTED OR OWNED BY RENTER
            // ======================
            $propCheck = DB::table('properties')->where('id', $request->property_id)->first();

            if ($propCheck) {
                if ($propCheck->status === 'occupied') {
                    return response()->json([
                        'status' => false,
                        'message' => 'This property is already rented out.'
                    ]);
                }

                if ($propCheck->owner_id == $request->renter_id) {
                    return response()->json([
                        'status' => false,
                        'message' => 'You cannot apply for your own property.'
                    ]);
                }
            }

            // ======================
            // CHECK DUPLICATE APPLY
            // ======================

            $existingApps = DB::select("
                SELECT id, status
                FROM rental_applications
                WHERE property_id = ?
                AND renter_id = ?
            ", [
                $request->property_id,
                $request->renter_id
            ]);

            $isReApply = false;

            if (count($existingApps) > 0) {
                $hasActive = false;
                foreach ($existingApps as $app) {
                    if ($app->status !== 'rejected') {
                        $hasActive = true;
                        break;
                    }
                }

                if ($hasActive) {
                    // Pending or approved — block re-apply
                    return response()->json([
                        "status" => false,
                        "message" => "You have already applied for this property"
                    ]);
                } else {
                    // All existing applications are rejected. Delete them so they can re-apply.
                    DB::delete("DELETE FROM rental_applications WHERE property_id = ? AND renter_id = ?", [
                        $request->property_id,
                        $request->renter_id
                    ]);
                    $isReApply = true;
                }
            }


            // ======================
            // SELF-HEALING DB SCHEMA UPDATE
            // ======================
            try {
                $columns = DB::select("SHOW COLUMNS FROM rental_applications LIKE 'bid_amount'");
                if (empty($columns)) {
                    DB::statement("ALTER TABLE rental_applications ADD COLUMN bid_amount DECIMAL(10,2) NULL AFTER family_size");
                    DB::statement("ALTER TABLE rental_applications ADD COLUMN bid_reason VARCHAR(500) NULL AFTER bid_amount");
                    DB::statement("ALTER TABLE rental_applications ADD COLUMN bid_status VARCHAR(50) DEFAULT 'pending' AFTER bid_reason");
                    DB::statement("ALTER TABLE rental_applications ADD COLUMN counter_offer_amount DECIMAL(10,2) NULL AFTER bid_status");
                }
            } catch (\Exception $e) {
                // Ignore or log
            }

            // ======================
            // INSERT APPLICATION
            // ======================

            DB::insert("
    INSERT INTO rental_applications
    (
        property_id, renter_id, full_name, phone, cnic,
        occupation, monthly_income, employer,
        move_in_date, tenancy_duration, family_size, message,
        bid_amount, bid_reason, bid_status,
        status, created_at
    )
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending','pending',NOW())
", [

    $request->property_id, $request->renter_id,
    $request->full_name, $request->phone, $request->cnic,
    $request->occupation, $request->monthly_income, $request->employer,
    $request->move_in_date, $request->tenancy_duration, $request->family_size, $request->message,
    $request->bid_amount, $request->bid_reason

]);


            // ======================
            // SEND NOTIFICATIONS
            // ======================
            $propInfo = DB::table('properties')->where('id', $request->property_id)->first();
            if ($propInfo) {
                $msg = $isReApply
                    ? $request->full_name . " has re-applied for " . $propInfo->title . " (previously rejected)"
                    : $request->full_name . " has applied for " . $propInfo->title;

                $notifTitle = $isReApply ? "Re-Application Received" : "New Application Received";

                if ($propInfo->owner_id) {
                    DB::insert("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, ?, NOW())", [
                        $propInfo->owner_id,
                        $notifTitle,
                        $msg,
                        "application"
                    ]);
                    \App\Helpers\FcmHelper::notifyUser($propInfo->owner_id, $notifTitle, $msg, "application");
                }
                if ($propInfo->manager_id && $propInfo->manager_id != $propInfo->owner_id) {
                    DB::insert("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, ?, NOW())", [
                        $propInfo->manager_id,
                        $notifTitle,
                        $msg,
                        "application"
                    ]);
                    \App\Helpers\FcmHelper::notifyUser($propInfo->manager_id, $notifTitle, $msg, "application");
                }
            }

            return response()->json([
                "status" => true,
                "message" => "Application submitted successfully"
            ]);


        } catch (\Exception $e) {

            return response()->json([
                "status" => false,
                "message" => "Error submitting application",
                "error" => $e->getMessage()
            ]);

        }

    }
    
     public function myApplications(Request $request)
    {

        // ======================
        // VALIDATION
        // ======================

        $validator = Validator::make($request->all(), [
            'renter_id' => 'required|integer|exists:users,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ]);
        }

        try {

            $renter_id = $request->renter_id;
            $status = $request->status; // optional filter

            // ======================
            // SELF-HEAL: Fix any old records where bid was rejected
            // but application status is still 'pending'
            // ======================
            DB::update("
                UPDATE rental_applications
                SET status = 'rejected',
                    reviewed_at = COALESCE(reviewed_at, NOW())
                WHERE renter_id = ?
                AND bid_status = 'rejected'
                AND status = 'pending'
            ", [$renter_id]);

            // SELF-HEAL: Fix any old records where bid was accepted
            // but application status is still 'pending'
            DB::update("
                UPDATE rental_applications
                SET bid_status = 'accepted'
                WHERE renter_id = ?
                AND status = 'approved'
                AND bid_amount IS NOT NULL
                AND bid_status = 'pending'
            ", [$renter_id]);

            // ======================
            // APPLICATION LIST
            // ======================

            $query = "
                SELECT 
                    ra.id as application_id,
                    ra.status,
                    ra.bid_status,
                    ra.bid_amount,
                    ra.counter_offer_amount,
                    ra.created_at as applied_at,
                    ra.reviewed_at,

                    p.id as property_id,
                    p.title,
                    p.city,
                    p.rent_amount,

                    (
                        SELECT image_url 
                        FROM property_images 
                        WHERE property_id = p.id 
                        LIMIT 1
                    ) as primary_image

                FROM rental_applications ra
                JOIN properties p ON p.id = ra.property_id

                WHERE ra.renter_id = ?
            ";

            $params = [$renter_id];

            // ======================
            // STATUS FILTER
            // ======================

            if ($status) {
                $query .= " AND ra.status = ?";
                $params[] = $status;
            }

            $query .= " ORDER BY ra.id DESC";

            $applications = DB::select($query, $params);

            // ======================
            // FORMAT DATA
            // ======================

            $data = [];

            foreach ($applications as $app) {

                $data[] = [
                    "application_id" => $app->application_id,
                    "property" => [
                        "id" => $app->property_id,
                        "title" => $app->title,
                        "city" => $app->city,
                        "rent_amount" => $app->rent_amount,
                        "primary_image" => $app->primary_image
                    ],
                    "status" => $app->status,
                    "bid_status" => $app->bid_status,
                    "bid_amount" => $app->bid_amount,
                    "counter_offer_amount" => $app->counter_offer_amount,
                    "applied_at" => $app->applied_at,
                    "reviewed_at" => $app->reviewed_at
                ];
            }

            // ======================
            // COUNTS
            // ======================

            $counts = DB::selectOne("
                SELECT 
                    COUNT(*) as total,
                    SUM(status = 'pending') as pending,
                    SUM(status = 'approved') as approved,
                    SUM(status = 'rejected') as rejected
                FROM rental_applications
                WHERE renter_id = ?
            ", [$renter_id]);

            return response()->json([
                "status" => true,
                "data" => $data,
                "counts" => $counts
            ]);

        } catch (\Exception $e) {

            return response()->json([
                "status" => false,
                "message" => "Error fetching applications",
                "error" => $e->getMessage()
            ]);

        }

    }

    public function respondCounter(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'application_id' => 'required|integer|exists:rental_applications,id',
            'renter_id' => 'required|integer|exists:users,id',
            'action' => 'required|in:accept,decline,counter',
            'new_bid_amount' => 'required_if:action,counter|numeric|min:0'
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()]);
        }

        try {
            $app = DB::select("SELECT property_id FROM rental_applications WHERE id = ?", [$request->application_id])[0];
            $propInfo = DB::table('properties')->where('id', $app->property_id)->first();

            if ($request->action === 'accept') {
                DB::update("
                    UPDATE rental_applications 
                    SET bid_status = 'accepted', status = 'approved', bid_amount = counter_offer_amount 
                    WHERE id = ?
                ", [$request->application_id]);

                // Notify Owner
                if ($propInfo && $propInfo->owner_id) {
                    DB::insert("INSERT INTO notifications (user_id, title, message, created_at) VALUES (?, 'Counter Offer Accepted', 'Renter has accepted your counter offer.', NOW())", [$propInfo->owner_id]);
                }

            } elseif ($request->action === 'decline') {
                DB::update("
                    UPDATE rental_applications 
                    SET bid_status = 'rejected'
                    WHERE id = ?
                ", [$request->application_id]);

                // Notify Owner
                if ($propInfo && $propInfo->owner_id) {
                    DB::insert("INSERT INTO notifications (user_id, title, message, created_at) VALUES (?, 'Counter Offer Declined', 'Renter has declined your counter offer.', NOW())", [$propInfo->owner_id]);
                }

            } elseif ($request->action === 'counter') {
                DB::update("
                    UPDATE rental_applications 
                    SET bid_status = 'pending', bid_amount = ?, counter_offer_amount = NULL 
                    WHERE id = ?
                ", [$request->new_bid_amount, $request->application_id]);

                // Notify Owner
                if ($propInfo && $propInfo->owner_id) {
                    DB::insert("INSERT INTO notifications (user_id, title, message, created_at) VALUES (?, 'New Bid Received', 'Renter has countered with a new bid of Rs {$request->new_bid_amount}.', NOW())", [$propInfo->owner_id]);
                }
            }

            return response()->json([
                "status" => true,
                "message" => "Response recorded successfully"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "message" => "Error processing response: " . $e->getMessage() . " on line " . $e->getLine(),
                "error" => $e->getMessage()
            ]);
        }
    }

}

