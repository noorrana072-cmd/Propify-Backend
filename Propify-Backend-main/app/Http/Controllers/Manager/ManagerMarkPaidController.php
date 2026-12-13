<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerMarkPaidController extends Controller
{
    public function markPaid(Request $request)
    {
        // ✅ Validation
        $request->validate([
            'lease_id' => 'required|exists:leases,id',
            'amount' => 'required|numeric',
            'payment_method' => 'required|string',
            'payment_date' => 'required|date',
            'manager_id' => 'required|exists:users,id'
        ]);

        try {

            // 🔍 Lease check
            $lease = DB::table('leases')
                ->where('id', $request->lease_id)
                ->first();

            if (!$lease) {
                return response()->json([
                    "status" => false,
                    "message" => "Lease not found"
                ]);
            }

            // 🔍 Check if an unpaid/pending record exists for this month/year
            $month = date('m', strtotime($request->payment_date));
            $year = date('Y', strtotime($request->payment_date));

            $unpaidRecord = DB::table('rent_payments')
                ->where('lease_id', $request->lease_id)
                ->whereMonth('payment_date', $month)
                ->whereYear('payment_date', $year)
                ->where('status', '!=', 'paid')
                ->first();

            if ($unpaidRecord) {
                // Update existing record
                DB::table('rent_payments')
                    ->where('id', $unpaidRecord->id)
                    ->update([
                        'amount' => $request->amount,
                        'payment_method' => $request->payment_method,
                        'payment_date' => $request->payment_date,
                        'status' => 'paid',
                        'updated_at' => now()
                    ]);
            } else {
                // Insert new record if none exists
                DB::table('rent_payments')->insert([
                    'lease_id' => $request->lease_id,
                    'amount' => $request->amount,
                    'payment_method' => $request->payment_method,
                    'payment_date' => $request->payment_date,
                    'status' => 'paid',
                    'created_at' => now()
                ]);
            }

            // 🔔 Notification
            DB::table('notifications')->insert([
                'user_id' => $lease->renter_id,
                'title' => 'Rent Paid Successfully',
                'type' => 'rent_paid',
                'is_read' => 0,
                'created_at' => now()
            ]);

            \App\Helpers\FcmHelper::notifyUser(
                $lease->renter_id, 
                'Rent Paid Successfully', 
                'Your rent has been marked as paid.', 
                'rent_paid'
            );


            return response()->json([
                "status" => true,
                "message" => "Rent marked as paid successfully"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "message" => "Error marking rent",
                "error" => $e->getMessage()
            ]);
        }
    }
}