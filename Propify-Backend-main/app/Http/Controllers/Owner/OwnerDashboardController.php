<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerDashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        $owner_id = $request->owner_id;

        if (!$owner_id) {
            return response()->json([
                'status' => false,
                'message' => 'owner_id is required'
            ]);
        }

        $year = $request->year ?? date('Y');

        // ───── STATS ─────
        $total_properties = DB::table('properties')
            ->where('owner_id', $owner_id)
            ->count();

        $occupied = DB::table('properties')
            ->where('owner_id', $owner_id)
            ->where('status', 'occupied')
            ->count();

        $vacant = DB::table('properties')
            ->where('owner_id', $owner_id)
            ->where('status', 'available')
            ->count();

        $new_applications = DB::table('rental_applications')
            ->join('properties', 'properties.id', '=', 'rental_applications.property_id')
            ->where('properties.owner_id', $owner_id)
            ->where('rental_applications.status', 'pending')
            ->count();

        // ───── PAYMENTS QUERY ─────
        $payments = DB::table('rent_payments')
            ->join('leases', 'leases.id', '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('properties.owner_id', $owner_id)
            ->whereYear('rent_payments.payment_date', $year)
            ->select(
                DB::raw('MONTH(rent_payments.payment_date) as month'),
                DB::raw('SUM(rent_payments.amount) as total'),
                DB::raw("SUM(CASE WHEN rent_payments.status='paid' THEN rent_payments.amount ELSE 0 END) as paid_total"),
                DB::raw("SUM(CASE WHEN rent_payments.status='pending' THEN rent_payments.amount ELSE 0 END) as pending_total")
            )
            ->groupBy(DB::raw('MONTH(rent_payments.payment_date)'))
            ->get()
            ->keyBy('month');

        // ───── MONTHS ─────
        $chart_labels = ['Jan','Feb','Mar','Apr','May','Jun',
                         'Jul','Aug','Sep','Oct','Nov','Dec'];

        $chart_values = [];
        $total_collected = 0;
        $total_pending   = 0;

        for ($m = 1; $m <= 12; $m++) {

            $monthData = $payments[$m] ?? null;

            $paid   = $monthData ? (float)$monthData->paid_total : 0;
            $pending = $monthData ? (float)$monthData->pending_total : 0;

            $chart_values[] = $paid;

            $total_collected += $paid;
            $total_pending   += $pending;
        }

        // ───── THIS MONTH / LAST MONTH ─────
        $current_month = (int) date('m');

        $this_month = $chart_values[$current_month - 1] ?? 0;
        $last_month = $current_month >= 2 ? $chart_values[$current_month - 2] : 0;

        $growth = $last_month > 0
            ? round((($this_month - $last_month) / $last_month) * 100, 1)
            : 0;

        // ───── FINAL RESPONSE ─────
        return response()->json([
            'status' => true,
            'stats'  => [
                'total_properties' => $total_properties,
                'occupied'         => $occupied,
                'vacant'           => $vacant,
                'new_applications' => $new_applications,
            ],
            'chart' => [
                'year'            => (int) $year,
                'labels'          => $chart_labels,
                'values'          => $chart_values,
                'this_month'      => $this_month,
                'last_month'      => $last_month,
                'growth'          => $growth,
                'total_collected' => $total_collected,
                'total_pending'   => $total_pending
            ]
        ]);
    }
}