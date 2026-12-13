<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerPropertyController extends Controller
{
    public function assignedProperties(Request $request)
    {
        $manager_id = $request->manager_id;

        if (!$manager_id) {
            return response()->json([
                "status" => false,
                "message" => "manager_id is required"
            ]);
        }

        $status = $request->status ?? 'all';
        $page = $request->page ?? 1;
        $per_page = $request->per_page ?? 15;

        $offset = ($page - 1) * $per_page;

        try {

            /// BASE QUERY
            $query = DB::table('properties as p')
                ->leftJoin('property_manager_assignments as pma', function($join) use ($manager_id) {
                    $join->on('p.id', '=', 'pma.property_id')
                         ->where('pma.manager_id', '=', $manager_id);
                })
                ->leftJoin('property_images as pi', function ($join) {
                    $join->on('pi.property_id', '=', 'p.id')
                         ->where('pi.is_primary', 1);
                })
                ->leftJoin('users as owner', 'owner.id', '=', 'p.owner_id')
                ->leftJoin('leases as l', function ($join) {
                    $join->on('l.property_id', '=', 'p.id')
                         ->where('l.status', 'active');
                })
                ->leftJoin('users as renter', 'renter.id', '=', 'l.renter_id')
                ->where(function($q) use ($manager_id) {
                    $q->where('pma.manager_id', $manager_id)
                      ->orWhere('p.manager_id', $manager_id);
                });

            /// FILTER
            if ($status == 'pending') {
                $query->where('pma.status', 'pending');
            } elseif ($status == 'active') {
                $query->where(function($q) {
                    $q->where('pma.status', 'accepted')
                      ->orWhereNull('pma.id');
                });
            }

            /// COUNTS
            $total = DB::table('properties as p')
                ->leftJoin('property_manager_assignments as pma', function($join) use ($manager_id) {
                    $join->on('p.id', '=', 'pma.property_id')
                         ->where('pma.manager_id', '=', $manager_id);
                })
                ->where(function($q) use ($manager_id) {
                    $q->where('pma.manager_id', $manager_id)
                      ->orWhere('p.manager_id', $manager_id);
                })->count();

            $active_count = DB::table('properties as p')
                ->leftJoin('property_manager_assignments as pma', function($join) use ($manager_id) {
                    $join->on('p.id', '=', 'pma.property_id')
                         ->where('pma.manager_id', '=', $manager_id);
                })
                ->where(function($q) use ($manager_id) {
                    $q->where('pma.manager_id', $manager_id)
                      ->orWhere('p.manager_id', $manager_id);
                })
                ->where(function($q) {
                    $q->where('pma.status', 'accepted')
                      ->orWhereNull('pma.id');
                })->count();

            $pending_count = DB::table('property_manager_assignments')
                ->where('manager_id', $manager_id)
                ->where('status', 'pending')
                ->count();

            /// GET DATA
            $data = $query
                ->select(
                    'pma.id as assignment_id',
                    'p.id as property_id',
                    'p.title as property_title',
                    'p.status as property_status',
                    'p.city',
                    'p.address',
                    'p.rent_amount',
                    'p.owner_id as owner_id',
                    'pma.status as assignment_status',
                    'pma.assigned_at',
                    'pma.accepted_at',
                    'pi.image_url as primary_image',
                    'owner.name as owner_name',
                    'renter.name as renter_name',
                    'l.id as lease_id'
                )
                ->offset($offset)
                ->limit($per_page)
                ->get();

            /// RESPONSE ARRAYS
            $pending_requests = [];
            $active_properties = [];

            foreach ($data as $item) {

                /// 🔹 PENDING
                if ($item->assignment_status == 'pending') {
                    $pending_requests[] = [
                        "assignment_id" => $item->assignment_id,
                        "property_id" => $item->property_id,
                        "property_title" => $item->property_title,
                        "property_status" => $item->property_status,
                        "primary_image" => $item->primary_image,
                        "city" => $item->city,
                        "rent_amount" => $item->rent_amount,
                        "owner_name" => $item->owner_name,
                        "assigned_at" => $item->assigned_at,
                    ];
                }

                /// 🔹 ACTIVE (ACCEPTED OR SELF-MANAGED)
                if ($item->assignment_status == 'accepted' || !$item->assignment_id) {

                    /// RENT STATUS
                    $rent_status = "unpaid";
                    $total_paid = 0;

                    if ($item->lease_id) {
                        $paid = DB::table('rent_payments')
                            ->where('lease_id', $item->lease_id)
                            ->whereMonth('payment_date', date('m'))
                            ->where('status', 'paid')
                            ->exists();

                        $rent_status = $paid ? "paid" : "unpaid";

                        // Calculate total paid rent for this property
                        try {
                            $total_paid = (float) DB::table('rent_payments')
                                ->where('lease_id', $item->lease_id)
                                ->where('status', 'paid')
                                ->sum('amount');
                        } catch (\Exception $e) {
                            $total_paid = 0;
                        }
                    }

                    $active_properties[] = [
                        "assignment_id" => $item->assignment_id ?? $item->property_id,
                        "property_id" => $item->property_id,
                        "property_title" => $item->property_title,
                        "property_status" => $item->property_status,
                        "primary_image" => $item->primary_image,
                        "city" => $item->city,
                        "rent_amount" => $item->rent_amount,
                        "owner_name" => $item->owner_name,
                        "renter_name" => $item->renter_name ?? "No Renter",
                        "rent_status" => $rent_status,
                        "total_paid" => $total_paid,
                        "accepted_at" => $item->accepted_at,
                        "is_self_managed" => ($item->assignment_id == null || $item->owner_id == $manager_id),
                    ];
                }
            }

            return response()->json([
                "status" => true,
                "pending_requests" => $pending_requests,
                "active_properties" => $active_properties,
                "counts" => [
                    "total" => $total,
                    "active" => $active_count,
                    "pending" => $pending_count
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "message" => "Error fetching properties",
                "error" => $e->getMessage()
            ]);
        }
    }
    
    
    
    //  ya controller ka function hau jio jab manager accept kr la ga owner ki request then ios card pa click kra to new scren pa ya api data show krvia ga 
     public function accept_property_detail_show(Request $request)
    {
        // ✅ Validation (ONLY property_id)
        $validator = Validator::make($request->all(), [
            'property_id' => 'required|integer|exists:properties,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid property_id',
                'errors' => $validator->errors()
            ], 422);
        }

        $property_id = $request->property_id;

        // ✅ Property
        $property = DB::table('properties')->where('id', $property_id)->first();

        // ✅ Primary Image
        $image = DB::table('property_images')
            ->where('property_id', $property_id)
            ->where('is_primary', 1)
            ->first();

        // ✅ Owner
        $owner = DB::table('users')->where('id', $property->owner_id)->first();

        // ✅ Lease + Renter
        $lease = DB::table('leases')
            ->where('property_id', $property_id)
            ->latest()
            ->first();

        $renter = null;

        if ($lease) {
            $renterUser = DB::table('users')->where('id', $lease->renter_id)->first();

            $renter = [
                'id' => $renterUser->id ?? null,
                'name' => $renterUser->name ?? null,
                'lease_id' => $lease->id,
                'lease_start' => $lease->lease_start,
                'lease_end' => $lease->lease_end,
                'lease_status' => $lease->status,
            ];
        }

        // ✅ Rent Status
        $rent = null;

        if ($lease) {
            $rent = DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->latest()
                ->first();
        }

        $rentStatus = [
            'month' => $rent ? date('F Y', strtotime($rent->payment_date)) : null,
            'amount' => $rent->amount ?? $property->rent_amount,
            'due_date' => $rent->payment_date ?? null,
            'status' => $rent->status ?? 'unpaid'
        ];

        // ✅ Total Paid Rent (Accumulated)
        $total_paid = 0;
        $rent_history = [];
        $months_paid = 0;
        $months_unpaid = 0;

        if ($lease) {
            // Get total paid amount
            $total_paid = (float) DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->where('status', 'paid')
                ->sum('amount');

            // Count paid months
            $months_paid = DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->where('status', 'paid')
                ->count();

            // Get full payment history ordered by date
            $payments = DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->orderBy('payment_date', 'desc')
                ->get();

            foreach ($payments as $pay) {
                $rent_history[] = [
                    'id' => $pay->id,
                    'month' => date('F Y', strtotime($pay->payment_date)),
                    'payment_date' => $pay->payment_date,
                    'amount' => (float) $pay->amount,
                    'status' => $pay->status,
                    'payment_method' => $pay->payment_method ?? 'N/A',
                ];
            }

            // Calculate unpaid months (from lease start to now)
            $lease_start = strtotime($lease->lease_start);
            $now = time();
            $total_months = 0;
            $cursor = $lease_start;
            while ($cursor <= $now) {
                $total_months++;
                $cursor = strtotime('+1 month', $cursor);
            }
            $months_unpaid = max(0, $total_months - $months_paid);
        }

        // ✅ Maintenance History
        $maintenance = DB::table('maintenance_requests')
            ->where('property_id', $property_id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $maintenanceHistory = [];

        foreach ($maintenance as $m) {
            $maintenanceHistory[] = [
                'id' => $m->id,
                'title' => $m->title,
                'date' => date('M d', strtotime($m->created_at)),
                'status' => $m->status
            ];
        }

        // ✅ Final Response
        return response()->json([
            'property' => [
                'id' => $property->id,
                'title' => $property->title,
                'city' => $property->city,
                'neighborhood' => $property->neighborhood ?? null,
                'rooms' => $property->rooms,
                'bathrooms' => $property->bathrooms,
                'rent_amount' => $property->rent_amount,
                'area_sqft' => $property->area_sqft,
                'primary_image' => $image ? url($image->image_url) : null,
            ],

            'owner' => [
                'id' => $owner->id,
                'name' => $owner->name,
                'phone' => $owner->phone,
            ],

            'renter' => $renter,

            'rent_status' => $rentStatus,

            'rent_summary' => [
                'total_paid' => $total_paid,
                'months_paid' => $months_paid,
                'months_unpaid' => $months_unpaid,
            ],

            'rent_history' => $rent_history,

            'maintenance_history' => $maintenanceHistory
        ]);
    }
}