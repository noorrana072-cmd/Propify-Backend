<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RenterDashboardController extends Controller
{

    public function dashboard(Request $request)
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

            // ======================
            // 1. ALL ACTIVE LEASES
            // ======================

            $leases = DB::select("
                SELECT 
                    l.id as lease_id,
                    l.lease_start,
                    l.lease_end,

                    p.id as property_id,
                    p.title,
                    p.city,
                    p.rent_amount,

                    (
                        SELECT image_url 
                        FROM property_images 
                        WHERE property_id = p.id 
                        LIMIT 1
                    ) as image

                FROM leases l
                JOIN properties p ON p.id = l.property_id
                WHERE l.renter_id = ?
                AND l.status = 'active'
            ", [$renter_id]);

            $properties = [];

            foreach ($leases as $lease) {
                // ======================
                // 2. RENT DUE FOR EACH LEASE
                // ======================

                $rent_due = DB::selectOne("
                    SELECT 
                        amount,
                        payment_date as due_date,
                        status
                    FROM rent_payments
                    WHERE lease_id = ?
                    AND status IN ('pending', 'paid')
                    ORDER BY payment_date ASC
                    LIMIT 1
                ", [$lease->lease_id]);

                // ======================
                // 3. RECENT ACTIVITY FOR EACH LEASE
                // ======================

                $rent_history = DB::select("
                    SELECT 
                        'rent' as type,
                        CONCAT('Rent paid for ', MONTHNAME(payment_date)) as title,
                        payment_date as date,
                        status
                    FROM rent_payments
                    WHERE lease_id = ?
                    AND status = 'paid'
                    ORDER BY payment_date DESC
                    LIMIT 3
                ", [$lease->lease_id]);

                // Fetch maintenance for this specific property
                $maintenance = DB::select("
                    SELECT 
                        'maintenance' as type,
                        title,
                        created_at as date,
                        status
                    FROM maintenance_requests
                    WHERE renter_id = ? AND property_id = ?
                    ORDER BY created_at DESC
                ", [$renter_id, $lease->property_id]);

                $activities = array_merge($rent_history, $maintenance);
                
                // Sort activities by date descending
                usort($activities, function($a, $b) {
                    return strtotime($b->date) - strtotime($a->date);
                });

                $properties[] = [
                    "id" => $lease->property_id,
                    "lease_id" => $lease->lease_id,
                    "title" => $lease->title,
                    "city" => $lease->city,
                    "rent" => $lease->rent_amount,
                    "image" => $lease->image,
                    "lease_start" => $lease->lease_start,
                    "lease_end" => $lease->lease_end,
                    "rent_due" => $rent_due ? [
                        "amount" => $rent_due->amount,
                        "due_date" => $rent_due->due_date,
                        "status" => $rent_due->status
                    ] : null,
                    "recent_activity" => $activities
                ];
            }

            // ======================
            // FINAL RESPONSE
            // ======================

            return response()->json([
                "status" => true,
                "properties" => $properties
            ]);

        } catch (\Exception $e) {

            return response()->json([
                "status" => false,
                "message" => "Error fetching dashboard",
                "error" => $e->getMessage()
            ]);
        }
    }

}