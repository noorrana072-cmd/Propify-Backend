<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerRentCollectionController extends Controller
{
    public function getRentCollection(Request $request)
{   
    $manager_id = $request->manager_id; // 👈 NEW
    $month = $request->month ?? date('m');
    $year  = $request->year ?? date('Y');
    $statusFilter = $request->status;
    

    // ❗ validation
    if (!$manager_id) {
        return response()->json([
            "error" => "manager_id is required"
        ], 400);
    }

    // ✅ SINGLE OPTIMIZED QUERY (No N+1 problem)
    $results = DB::select("
        SELECT 
            l.id as lease_id,
            l.renter_id,
            u.name as renter_name,
            u.profile_photo,
            p.title as property_title,
            p.rent_amount as base_rent,
            rp.amount as payment_amount,
            rp.payment_date,
            rp.status as payment_status
        FROM leases l
        JOIN users u ON u.id = l.renter_id
        JOIN properties p ON p.id = l.property_id
        LEFT JOIN rent_payments rp ON rp.lease_id = l.id 
            AND MONTH(rp.payment_date) = ? 
            AND YEAR(rp.payment_date) = ?
        WHERE l.status = 'active'
        AND l.manager_id = ?
    ", [$month, $year, $manager_id]);

    $data = [];
    $collected = 0;
    $pending = 0;
    $counts = ["unpaid" => 0, "partial" => 0, "paid" => 0];

    foreach ($results as $row) {
        $status = $row->payment_status ?? 'unpaid';
        $amount = ($status == 'paid') ? $row->payment_amount : $row->base_rent;
        $due_date = $row->payment_date ?? date('Y-m-d');

        if ($statusFilter && $status !== $statusFilter) {
            continue;
        }

        if ($status == 'paid') {
            $collected += $amount;
        } else {
            $pending += $amount;
        }

        if (isset($counts[$status])) {
            $counts[$status]++;
        }

        $data[] = [
            "lease_id" => $row->lease_id,
            "renter_id" => $row->renter_id,
            "renter_name" => $row->renter_name,
            "renter_photo" => $row->profile_photo,
            "property_title" => $row->property_title,
            "amount" => (float)$amount,
            "due_date" => $due_date,
            "payment_status" => $status
        ];
    }

    return response()->json([
        "summary" => [
            "collected" => $collected,
            "pending" => $pending,
            "total" => $collected + $pending
        ],
        "renters" => $data,
        "counts" => $counts
    ]);
}
}