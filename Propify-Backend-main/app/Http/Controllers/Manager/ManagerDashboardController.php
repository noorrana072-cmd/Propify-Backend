<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller; // 🔥 IMPORTANT FIX
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerDashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        $manager_id = $request->manager_id;

        if (!$manager_id) {
            return response()->json([
                "status" => false,
                "message" => "manager_id is required"
            ]);
        }

        try {

            $assigned_count = DB::table('property_manager_assignments')
                ->where('manager_id', $manager_id)
                ->where('status', 'accepted')
                ->count();

            $self_managed_count = DB::table('properties')
                ->where('manager_id', $manager_id)
                ->whereNotExists(function($q) use ($manager_id) {
                    $q->select(DB::raw(1))
                      ->from('property_manager_assignments')
                      ->whereRaw('property_manager_assignments.property_id = properties.id')
                      ->where('manager_id', $manager_id)
                      ->where('status', 'accepted');
                })
                ->count();

            $assigned_properties = $assigned_count + $self_managed_count;

            $pending_rent = DB::table('leases as l')
                ->where('l.manager_id', $manager_id)
                ->where('l.status', 'active')
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('rent_payments as rp')
                        ->whereRaw('rp.lease_id = l.id')
                        ->whereMonth('rp.payment_date', date('m'))
                        ->where('rp.status', 'paid');
                })
                ->count();

            $maintenance_jobs = DB::table('maintenance_requests')
                ->where('manager_id', $manager_id)
                ->whereIn('status', ['open', 'in_progress'])
                ->count();

            $unread_messages = DB::table('messages')
                ->where('receiver_id', $manager_id)
                ->where('is_read', 0)
                ->count();

            $activity_feed = [];

            if ($pending_rent > 0) {
                $activity_feed[] = [
                    'icon' => 'pending_actions_rounded',
                    'title' => 'Rent Payments Pending',
                    'subtitle' => "$pending_rent properties have unpaid rent invoices.",
                    'trailingText' => 'Pending',
                    'type' => 'warning'
                ];
            }

            if ($maintenance_jobs > 0) {
                $activity_feed[] = [
                    'icon' => 'construction_rounded',
                    'title' => 'Maintenance Required',
                    'subtitle' => "$maintenance_jobs jobs need attention.",
                    'trailingText' => 'Open',
                    'type' => 'info'
                ];
            }

            $recent_lease = DB::table('leases as l')
                ->join('properties as p', 'l.property_id', '=', 'p.id')
                ->where('l.manager_id', $manager_id)
                ->where('l.status', 'active')
                ->orderBy('l.created_at', 'desc')
                ->select('p.title', 'l.created_at')
                ->first();

            if ($recent_lease) {
                $activity_feed[] = [
                    'icon' => 'check_circle_rounded',
                    'title' => 'Lease Activated',
                    'subtitle' => "Renter successfully onboarded to {$recent_lease->title}.",
                    'trailingText' => 'Completed',
                    'type' => 'success'
                ];
            }

            return response()->json([
                "status" => true,
                "data" => [
                    "assigned_properties" => $assigned_properties,
                    "pending_rent" => $pending_rent,
                    "maintenance_jobs" => $maintenance_jobs,
                    "unread_messages" => $unread_messages,
                    "activity_feed" => $activity_feed
                ]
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