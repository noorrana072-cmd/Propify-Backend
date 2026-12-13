<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerFinancialReportController extends Controller
{
    public function manager_report(Request $request)
    {
        $manager_id = $request->manager_id;
        $month      = $request->month;  // optional: "2026-05"
        $year       = $request->year;   // optional: "2026"

        if (!$manager_id) {
            return response()->json([
                'status'  => false,
                'message' => 'manager_id is required'
            ]);
        }

        // ── BASE QUERY ──
        // Manager ki woh properties jo leases mein hain
        $base = DB::table('rent_payments')
            ->join('leases',      'leases.id',      '=', 'rent_payments.lease_id')
            ->join('properties',  'properties.id',  '=', 'leases.property_id')
            ->where('leases.manager_id', $manager_id);

        // ── MONTH FILTER ──
        if ($month) {
            $base->whereMonth('rent_payments.payment_date',
                        date('m', strtotime($month)))
                 ->whereYear('rent_payments.payment_date',
                        date('Y', strtotime($month)));
        }

        // ── YEAR FILTER ──
        if ($year) {
            $base->whereYear('rent_payments.payment_date', $year);
        }

        // ── TOTAL COLLECTED ──
        $total_collected = (clone $base)
            ->where('rent_payments.status', 'paid')
            ->sum('rent_payments.amount');

        // ── TOTAL PENDING ──
        $total_pending = (clone $base)
            ->where('rent_payments.status', 'pending')
            ->sum('rent_payments.amount');

        // ── MONTHLY CHART (12 months fixed array) ──
        $chart_year = $year ?? date('Y');

        $chart_data = DB::table('rent_payments')
            ->join('leases',     'leases.id',     '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('leases.manager_id', $manager_id)
            ->whereYear('rent_payments.payment_date', $chart_year)
            ->select(
                DB::raw('MONTH(rent_payments.payment_date) as month'),
                DB::raw('SUM(CASE WHEN rent_payments.status = "paid"
                              THEN rent_payments.amount ELSE 0 END) as total')
            )
            ->groupBy(DB::raw('MONTH(rent_payments.payment_date)'))
            ->get()
            ->keyBy('month');

        // 12 months ka fixed array — empty months = 0
        $monthly_chart = [];
        $month_names = ['Jan','Feb','Mar','Apr','May','Jun',
                        'Jul','Aug','Sep','Oct','Nov','Dec'];
        for ($m = 1; $m <= 12; $m++) {
            $monthly_chart[] = [
                'month' => $m,
                'label' => $month_names[$m - 1],
                'total' => isset($chart_data[$m])
                            ? (float) $chart_data[$m]->total
                            : 0,
            ];
        }

        // ── PER PROPERTY BREAKDOWN ──
        $properties = DB::table('rent_payments')
            ->join('leases',     'leases.id',     '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('leases.manager_id', $manager_id)
            ->select(
                'properties.id',
                'properties.title',
                'properties.city',
                'properties.rent_amount',
                DB::raw("SUM(CASE WHEN rent_payments.status = 'paid'
                              THEN rent_payments.amount ELSE 0 END) as collected"),
                DB::raw("SUM(CASE WHEN rent_payments.status = 'pending'
                              THEN rent_payments.amount ELSE 0 END) as pending")
            )
            ->groupBy('properties.id', 'properties.title',
                      'properties.city', 'properties.rent_amount')
            ->get();

        // ── THIS MONTH GROWTH ──
        $this_month  = (int) date('m');
        $this_year   = (int) date('Y');

        $this_m_total = DB::table('rent_payments')
            ->join('leases',     'leases.id',     '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('leases.manager_id', $manager_id)
            ->where('rent_payments.status', 'paid')
            ->whereMonth('rent_payments.payment_date', $this_month)
            ->whereYear('rent_payments.payment_date', $this_year)
            ->sum('rent_payments.amount');

        $last_m       = $this_month === 1 ? 12 : $this_month - 1;
        $last_m_year  = $this_month === 1 ? $this_year - 1 : $this_year;

        $last_m_total = DB::table('rent_payments')
            ->join('leases',     'leases.id',     '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('leases.manager_id', $manager_id)
            ->where('rent_payments.status', 'paid')
            ->whereMonth('rent_payments.payment_date', $last_m)
            ->whereYear('rent_payments.payment_date', $last_m_year)
            ->sum('rent_payments.amount');

        $growth = $last_m_total > 0
            ? round((($this_m_total - $last_m_total) / $last_m_total) * 100, 1)
            : 0;

        return response()->json([
            'status'          => true,
            'manager_id'      => (int) $manager_id,
            'filter'          => [
                'month' => $month ?? null,
                'year'  => $chart_year,
            ],
            'summary'         => [
                'total_collected' => (float) $total_collected,
                'total_pending'   => (float) $total_pending,
                'this_month'      => (float) $this_m_total,
                'last_month'      => (float) $last_m_total,
                'growth_percent'  => $growth,
            ],
            'monthly_chart'   => $monthly_chart,
            'properties'      => $properties,
        ]);
    }
}