<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerPropertyDetailController extends Controller
{
    public function propertyDetail(Request $request)
    {
        $property_id = $request->property_id;

        if (!$property_id) {
            return response()->json([
                "status" => false,
                "message" => "property_id is required"
            ]);
        }

        try {

            /// 🔹 PROPERTY
            $property = DB::table('properties as p')
                ->leftJoin('property_images as pi', function ($join) {
                    $join->on('pi.property_id', '=', 'p.id')
                         ->where('pi.is_primary', 1);
                })
                ->where('p.id', $property_id)
                ->select(
                    'p.id',
                    'p.title',
                    'p.description',
                    'p.city',
                    'p.address as neighborhood',
                    'p.rooms',
                    'p.bathrooms',
                    'p.rent_amount',
                    'p.area_sqft',
                    'pi.image_url as primary_image',
                    'p.owner_id'
                )
                ->first();

            if (!$property) {
                return response()->json([
                    "status" => false,
                    "message" => "Property not found"
                ]);
            }

            /// 🔹 OWNER
            $owner = DB::table('users')
                ->where('id', $property->owner_id)
                ->select('id', 'name', 'phone')
                ->first();

            /// 🔹 RENTER + LEASE
            $lease = DB::table('leases')
                ->where('property_id', $property_id)
                ->where('status', 'active')
                ->first();

            $renter = null;

            if ($lease) {
                $renter_user = DB::table('users')
                    ->where('id', $lease->renter_id)
                    ->first();

                $renter = [
                    "id" => $renter_user->id,
                    "name" => $renter_user->name,
                    "lease_id" => $lease->id,
                    "lease_start" => $lease->lease_start,
                    "lease_end" => $lease->lease_end,
                    "lease_status" => $lease->status
                ];
            }

            /// 🔹 RENT STATUS
            $rent_status = null;

            if ($lease) {
                $paid = DB::table('rent_payments')
                    ->where('lease_id', $lease->id)
                    ->whereMonth('payment_date', date('m'))
                    ->where('status', 'paid')
                    ->exists();

                $rent_status = [
                    "month" => date('F Y'),
                    "amount" => $property->rent_amount,
                    "due_date" => date('Y-m-t'),
                    "status" => $paid ? "paid" : "unpaid"
                ];
            }

            /// 🔹 MAINTENANCE HISTORY
            $maintenance = DB::table('maintenance_requests')
                ->where('property_id', $property_id)
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get();

            $maintenance_history = [];

            foreach ($maintenance as $m) {
                $maintenance_history[] = [
                    "id" => $m->id,
                    "title" => $m->title,
                    "date" => date('M d', strtotime($m->created_at)),
                    "status" => $m->status,
                    "vendor_assigned" => $m->status == 'in_progress' ? true : false
                ];
            }

            return response()->json([
                "status" => true,
                "property" => [
                    "id" => $property->id,
                    "title" => $property->title,
                    "description" => $property->description,
                    "city" => $property->city,
                    "neighborhood" => $property->neighborhood,
                    "rooms" => $property->rooms,
                    "bathrooms" => $property->bathrooms,
                    "rent_amount" => $property->rent_amount,
                    "area_sqft" => $property->area_sqft,
                    "primary_image" => $property->primary_image
                ],
                "owner" => $owner,
                "renter" => $renter,
                "rent_status" => $rent_status,
                "maintenance_history" => $maintenance_history
            ]);

        } catch (\Exception $e) {
            return response()->json([
                "status" => false,
                "message" => "Error fetching property detail",
                "error" => $e->getMessage()
            ]);
        }
    }
}