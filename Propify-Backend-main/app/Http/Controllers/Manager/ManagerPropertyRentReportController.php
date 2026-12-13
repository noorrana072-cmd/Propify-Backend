<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerPropertyRentReportController extends Controller
{
    public function getReport(Request $request)
    {
        $property_id = $request->property_id;

        if (!$property_id) {
            return response()->json([
                'status' => false,
                'message' => 'property_id is required'
            ]);
        }

        try {
            // ── PROPERTY INFO ──
            $property = DB::table('properties')->where('id', $property_id)->first();

            if (!$property) {
                return response()->json([
                    'status' => false,
                    'message' => 'Property not found'
                ]);
            }

            // ── OWNER ──
            $owner = DB::table('users')->where('id', $property->owner_id)->first();

            // ── ACTIVE LEASE ──
            $lease = DB::table('leases')
                ->where('property_id', $property_id)
                ->latest()
                ->first();

            if (!$lease) {
                return response()->json([
                    'status' => true,
                    'property' => [
                        'title' => $property->title,
                        'city' => $property->city,
                        'rent_amount' => $property->rent_amount,
                    ],
                    'renter_name' => null,
                    'lease_period' => null,
                    'summary' => [
                        'total_paid' => 0,
                        'total_pending' => 0,
                        'months_paid' => 0,
                        'months_unpaid' => 0,
                        'total_months' => 0,
                    ],
                    'payments' => [],
                ]);
            }

            // ── RENTER ──
            $renter = DB::table('users')->where('id', $lease->renter_id)->first();

            // ── ALL PAYMENTS ──
            $payments = DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->orderBy('payment_date', 'desc')
                ->get();

            $total_paid = 0;
            $total_pending = 0;
            $months_paid = 0;
            $payment_list = [];

            foreach ($payments as $pay) {
                if ($pay->status == 'paid') {
                    $total_paid += (float) $pay->amount;
                    $months_paid++;
                } else {
                    $total_pending += (float) $pay->amount;
                }

                $payment_list[] = [
                    'id'             => $pay->id,
                    'month'          => date('F Y', strtotime($pay->payment_date)),
                    'payment_date'   => $pay->payment_date,
                    'amount'         => (float) $pay->amount,
                    'status'         => $pay->status,
                    'payment_method' => $pay->payment_method ?? 'N/A',
                    'reference'      => $pay->transaction_reference ?? null,
                ];
            }

            // ── GENERATE MISSING UNPAID MONTHS ──
            // Build a set of months that already have a payment record
            $paidMonths = [];
            foreach ($payments as $pay) {
                $paidMonths[] = date('Y-m', strtotime($pay->payment_date));
            }

            // Determine the maximum date to walk to (either today or the latest payment date)
            $now = time();
            $max_date = $now;
            foreach ($payments as $pay) {
                $pay_time = strtotime($pay->payment_date);
                if ($pay_time > $max_date) {
                    $max_date = $pay_time;
                }
            }

            // Walk every month from lease_start to the max date
            $lease_start   = strtotime($lease->lease_start);
            $total_months  = 0;
            $cursor        = $lease_start;

            // Normalize the max date to the end of its month to ensure we loop through it fully
            $end_target = strtotime(date('Y-m-t 23:59:59', $max_date));

            while ($cursor <= $end_target) {
                $total_months++;
                $monthKey = date('Y-m', $cursor);
                if (!in_array($monthKey, $paidMonths)) {
                    // This month has no payment record → inject as unpaid
                    $unpaidAmount = (float) $property->rent_amount;
                    $total_pending += $unpaidAmount;
                    $payment_list[] = [
                        'id'             => null,
                        'month'          => date('F Y', $cursor),
                        'payment_date'   => date('Y-m-d', $cursor),
                        'amount'         => $unpaidAmount,
                        'status'         => 'unpaid',
                        'payment_method' => 'N/A',
                        'reference'      => null,
                    ];
                }
                $cursor = strtotime('+1 month', $cursor);
            }

            // Sort payment_list descending by payment_date
            usort($payment_list, function ($a, $b) {
                return strcmp($b['payment_date'], $a['payment_date']);
            });

            $months_unpaid = max(0, $total_months - $months_paid);

            return response()->json([
                'status'       => true,
                'property'     => [
                    'title'      => $property->title,
                    'city'       => $property->city,
                    'rent_amount'=> $property->rent_amount,
                    'owner_name' => $owner->name ?? 'N/A',
                ],
                'renter_name'  => $renter->name ?? 'N/A',
                'lease_period' => [
                    'start'  => $lease->lease_start,
                    'end'    => $lease->lease_end,
                    'status' => $lease->status,
                ],
                'summary' => [
                    'total_paid'    => (float) $total_paid,
                    'total_pending' => (float) $total_pending,
                    'months_paid'   => $months_paid,
                    'months_unpaid' => $months_unpaid,
                    'total_months'  => $total_months,
                ],
                'payments' => $payment_list,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error fetching report',
                'error'   => $e->getMessage()
            ]);
        }
    }
}
