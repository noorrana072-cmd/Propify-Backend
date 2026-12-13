<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RenterPaymentController extends Controller
{

    public function getPayments(Request $request)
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
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ]);
        }

        try {

            $renter_id = $request->renter_id;
            $property_id = $request->property_id;

            // ======================
            // CURRENT DUE
            // ======================

            if ($property_id) {
                $current_due = DB::selectOne("
                    SELECT 
                        rp.lease_id,
                        rp.amount,
                        rp.payment_date as due_date,
                        rp.status,
                        p.title as property_title,
                        p.id as property_id
                    FROM rent_payments rp
                    JOIN leases l ON rp.lease_id = l.id
                    JOIN properties p ON l.property_id = p.id
                    WHERE rp.lease_id = (SELECT id FROM leases WHERE renter_id = ? AND property_id = ? AND status = 'active' LIMIT 1)
                    AND rp.status IN ('pending','unpaid')
                    ORDER BY rp.payment_date ASC
                    LIMIT 1
                ", [$renter_id, $property_id]);
            } else {
                // Find oldest pending payment across all active leases
                $current_due = DB::selectOne("
                    SELECT 
                        rp.lease_id,
                        rp.amount,
                        rp.payment_date as due_date,
                        rp.status,
                        p.title as property_title,
                        p.id as property_id
                    FROM rent_payments rp
                    JOIN leases l ON rp.lease_id = l.id
                    JOIN properties p ON l.property_id = p.id
                    WHERE l.renter_id = ? AND l.status = 'active'
                    AND rp.status IN ('pending','unpaid')
                    ORDER BY rp.payment_date ASC
                    LIMIT 1
                ", [$renter_id]);
            }

            // ======================
            // PAYMENT HISTORY
            // ======================
            
            if ($property_id) {
                $history = DB::select("
                    SELECT 
                        rp.id,
                        DATE_FORMAT(rp.payment_date, '%M %Y') as month,
                        rp.amount,
                        rp.payment_date,
                        rp.status,
                        p.title as property_title
                    FROM rent_payments rp
                    JOIN leases l ON rp.lease_id = l.id
                    JOIN properties p ON l.property_id = p.id
                    WHERE rp.lease_id = (SELECT id FROM leases WHERE renter_id = ? AND property_id = ? AND status = 'active' LIMIT 1)
                    AND rp.status = 'paid'
                    ORDER BY rp.payment_date DESC
                    LIMIT 15
                ", [$renter_id, $property_id]);
            } else {
                $history = DB::select("
                    SELECT 
                        rp.id,
                        DATE_FORMAT(rp.payment_date, '%M %Y') as month,
                        rp.amount,
                        rp.payment_date,
                        rp.status,
                        p.title as property_title
                    FROM rent_payments rp
                    JOIN leases l ON rp.lease_id = l.id
                    JOIN properties p ON l.property_id = p.id
                    WHERE l.renter_id = ? AND l.status = 'active'
                    AND rp.status = 'paid'
                    ORDER BY rp.payment_date DESC
                    LIMIT 15
                ", [$renter_id]);
            }

            return response()->json([
                "status" => true,

                "current_due" => $current_due ? [
                    "lease_id" => $current_due->lease_id,
                    "amount" => $current_due->amount,
                    "due_date" => $current_due->due_date,
                    "status" => $current_due->status,
                    "property_title" => $current_due->property_title,
                    "property_id" => $current_due->property_id
                ] : null,

                "payment_history" => $history

            ]);

        } catch (\Throwable $e) {

            return response()->json([
                "status" => false,
                "message" => "Error fetching payments",
                "error" => $e->getMessage(),
                "file" => $e->getFile(),
                "line" => $e->getLine()
            ]);

        }

    }

    public function payRent(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'lease_id'       => 'required|integer|exists:leases,id',
            'payment_method' => 'required|string',
            'amount'         => 'required|numeric',
            'phone_number'   => 'required_if:payment_method,JazzCash,EasyPaisa,Easypaisa|nullable|digits:11' // ✅ ONLY 11 DIGITS
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ]);
        }

        try {
            // 🔍 Fetch Lease & Renter Details
            $lease = DB::table('leases as l')
                ->join('users as u', 'u.id', '=', 'l.renter_id')
                ->join('properties as p', 'p.id', '=', 'l.property_id')
                ->where('l.id', $request->lease_id)
                ->select('l.*', 'u.email as renter_email', 'u.name as renter_name', 'p.title as property_title')
                ->first();

            if (!$lease) {
                return response()->json(['status' => false, 'message' => 'Lease not found']);
            }

            // 🔍 Oldest unpaid record
            $payment = DB::table('rent_payments')
                ->where('lease_id', $request->lease_id)
                ->where('status', '!=', 'paid')
                ->orderBy('payment_date', 'asc')
                ->first();

            if (!$payment) {
                return response()->json(['status' => false, 'message' => 'No pending rent found']);
            }

            // 🚀 PAYMENT SIMULATION 🚀
            $transactionId = $request->transaction_id ?? ('PAY' . time() . rand(1000, 9999));

            DB::beginTransaction();

            // ✅ Update Payment
            DB::table('rent_payments')
                ->where('id', $payment->id)
                ->update([
                    'status'                => 'paid',
                    'payment_method'        => $request->payment_method,
                    'payment_date'          => now(),
                    'transaction_reference' => $transactionId,
                ]);

            // 🔔 Notification
            DB::table('notifications')->insert([
                'user_id'    => $lease->renter_id,
                'title'      => 'Rent Paid Successfully',
                'message'    => "Aapki PKR {$request->amount} ki rent payment {$lease->property_title} ke liye record ho gayi.",
                'type'       => 'rent_paid',
                'is_read'    => 0,
                'created_at' => now()
            ]);

            // 🔥 Send Push Notification
            \App\Helpers\FcmHelper::notifyUser(
                $lease->renter_id, 
                'Rent Paid Successfully', 
                "Aapki PKR {$request->amount} ki rent payment {$lease->property_title} ke liye record ho gayi.", 
                'rent_paid'
            );


            DB::commit();

            // 📧 EMAIL SENDING
            try {
                \Illuminate\Support\Facades\Mail::raw(
                    "Hello {$lease->renter_name},\n\nYour rent payment of PKR {$request->amount} for '{$lease->property_title}' has been successfully processed via {$request->payment_method}.\n\nTransaction ID: {$transactionId}\nDate: " . now()->toDateTimeString() . "\n\nThank you for choosing Propify!",
                    function ($message) use ($lease) {
                        $message->to($lease->renter_email)
                                ->subject('Rent Payment Confirmation - Propify');
                    }
                );
            } catch (\Exception $mailEx) {
                \Illuminate\Support\Facades\Log::error("Mail Error: " . $mailEx->getMessage());
            }

            return response()->json([
                'status'         => true,
                'message'        => 'Payment processed successfully via ' . $request->payment_method,
                'transaction_id' => $transactionId
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(), // ✅ Show actual error
                'error'   => $e->getMessage()
            ]);
        }
    }
}