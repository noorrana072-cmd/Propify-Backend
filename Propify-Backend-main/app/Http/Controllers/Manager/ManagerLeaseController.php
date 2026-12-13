<?php
namespace App\Http\Controllers\Manager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManagerLeaseController extends Controller
{
    public function activateLease(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'property_id'     => 'required|exists:properties,id',
            'renter_id'       => 'required|exists:users,id',
            'manager_id'      => 'required|exists:users,id',
            'lease_start'     => 'required|date',
            'lease_end'       => 'required|date|after:lease_start',
            'security_deposit'=> 'required|numeric',
            'rent_amount'     => 'required|numeric', // ✅ Now explicitly required
            'rent_due_day'    => 'required|integer|min:1|max:31',
            'special_notes'   => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()
            ], 422);
        }

        $existingLease = DB::table('leases')
            ->where('property_id', $request->property_id)
            ->where('status', 'active')
            ->first();

        if ($existingLease) {
            return response()->json([
                'status' => 'error',
                'message' => 'This property already has an active lease'
            ], 400);
        }

        DB::beginTransaction();

        try {
            $leaseId = DB::table('leases')->insertGetId([
                'property_id'      => $request->property_id,
                'renter_id'        => $request->renter_id,
                'manager_id'       => $request->manager_id,
                'lease_start'      => $request->lease_start,
                'lease_end'        => $request->lease_end,
                'security_deposit' => $request->security_deposit,
                'rent_amount'      => $request->rent_amount, // ✅ Use UI provided rent
                'rent_due_day'     => $request->rent_due_day,
                'status'           => 'active',
                'created_at'       => now()
            ]);

            // ✅ INITIAL PAYMENT GENERATION (Advance Rent + Security Deposit)
            DB::table('rent_payments')->insert([
                'lease_id'       => $leaseId,
                'amount'         => (float)$request->security_deposit + (float)$request->rent_amount, // ✅ Explicit cast
                'payment_method' => 'cash', // Use a valid enum value
                'payment_date'   => $request->lease_start, // Due on start date
                'status'         => 'pending', // Use a valid enum value
                'created_at'     => now(),
            ]);

            DB::table('properties')
                ->where('id', $request->property_id)
                ->update(['status' => 'occupied']);

            DB::table('rental_applications')
                ->where('property_id', $request->property_id)
                ->where('renter_id', $request->renter_id)
                ->update(['status' => 'approved']);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Lease activated successfully',
                'lease_id' => $leaseId
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(), // ✅ Show actual error to debug
            ], 500);
        }
    }
}