<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerPropertyDetailController extends Controller
{

public function owner_pro_Detail(Request $request)
{

    // =========================
    // VALIDATION
    // =========================

    $validator = Validator::make($request->all(), [
        'property_id' => 'required|integer|exists:properties,id'
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'errors' => $validator->errors()
        ]);
    }

    $property_id = $request->property_id;

    try {

        // =========================
        // PROPERTY DETAIL
        // =========================

        $property = DB::selectOne("
            SELECT *
            FROM properties
            WHERE id = ?
        ", [$property_id]);

        if (!$property) {
            return response()->json([
                'status' => false,
                'message' => 'Property not found'
            ]);
        }

        // =========================
        // PROPERTY IMAGES
        // =========================

        $images = DB::select("
            SELECT id,image_url AS url,is_primary
            FROM property_images
            WHERE property_id = ?
            ORDER BY is_primary DESC
        ", [$property_id]);


        // =========================
        // PROPERTY AMENITIES
        // =========================

        $amenities = DB::select("
            SELECT a.id,a.name
            FROM property_amenities pa
            JOIN amenities a ON a.id = pa.amenity_id
            WHERE pa.property_id = ?
        ", [$property_id]);


        // =========================
        // ASSIGNED MANAGER
        // =========================

        $manager = DB::selectOne("
            SELECT 
            u.id,
            u.name,
            u.phone,
            pma.status AS assignment_status
            FROM property_manager_assignments pma
            JOIN users u ON u.id = pma.manager_id
            WHERE pma.property_id = ?
            LIMIT 1
        ", [$property_id]);


        if (!$manager) {

            $manager = [
                "message" => "Currently, no manager is assigned."
            ];

        }


        return response()->json([

            'status' => true,
            'message' => 'Property detail fetched successfully',

            'data' => [

                'property' => $property,
                'images' => $images,
                'amenities' => $amenities,
                'assigned_manager' => $manager,
                'created_at' => $property->created_at

            ]

        ]);

    } catch (\Exception $e) {

        return response()->json([
            'status' => false,
            'message' => 'Error fetching property detail',
            'error' => $e->getMessage()
        ]);

    }

}

}