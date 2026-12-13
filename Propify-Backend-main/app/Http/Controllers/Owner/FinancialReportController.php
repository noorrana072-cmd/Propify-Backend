<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinancialReportController extends Controller
{
    public function owner_report(Request $request)
    {
        $owner_id = $request->owner_id;
        $month = $request->month;
        $year = $request->year;

        if (!$owner_id) {
            return response()->json([
                'status' => false,
                'message' => 'owner_id is required'
            ]);
        }

        // 🔥 BASE QUERY
        $query = DB::table('rent_payments')
            ->join('leases', 'leases.id', '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('properties.owner_id', $owner_id);

        // 📅 MONTH FILTER
        if ($month) {
            $query->whereMonth('rent_payments.payment_date', date('m', strtotime($month)))
                  ->whereYear('rent_payments.payment_date', date('Y', strtotime($month)));
        }

        // 📅 YEAR FILTER
        if ($year) {
            $query->whereYear('rent_payments.payment_date', $year);
        }

        // 💰 TOTAL INCOME
        $total_income = (clone $query)
            ->where('rent_payments.status', 'paid')
            ->sum('rent_payments.amount');

        // ❌ TOTAL PENDING
        $total_pending = (clone $query)
            ->where('rent_payments.status', 'pending')
            ->sum('rent_payments.amount');

        // 📊 MONTHLY CHART
        $monthly_chart = DB::table('rent_payments')
            ->join('leases', 'leases.id', '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('properties.owner_id', $owner_id)
            ->select(
                DB::raw('MONTH(rent_payments.payment_date) as month'),
                DB::raw('SUM(CASE WHEN rent_payments.status = "paid" THEN rent_payments.amount ELSE 0 END) as total')
            )
            ->groupBy(DB::raw('MONTH(rent_payments.payment_date)'))
            ->get();

        // 🏠 PROPERTY BREAKDOWN
        $properties = DB::table('rent_payments')
            ->join('leases', 'leases.id', '=', 'rent_payments.lease_id')
            ->join('properties', 'properties.id', '=', 'leases.property_id')
            ->where('properties.owner_id', $owner_id)
            ->select(
                'properties.title',
                DB::raw("SUM(CASE WHEN rent_payments.status = 'paid' THEN rent_payments.amount ELSE 0 END) as collected"),
                DB::raw("SUM(CASE WHEN rent_payments.status = 'pending' THEN rent_payments.amount ELSE 0 END) as pending")
            )
            ->groupBy('properties.id', 'properties.title')
            ->get();

        return response()->json([
            'status' => true,
            'total_income' => $total_income,
            'total_pending' => $total_pending,
            'monthly_chart' => $monthly_chart,
            'properties' => $properties
        ]);
    }
}