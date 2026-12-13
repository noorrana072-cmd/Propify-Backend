<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RenterPropertyDetailController extends Controller
{

   public function PropertyDetail(Request $request)
{

    // =========================
    // VALIDATION
    // =========================

    $validator = Validator::make($request->all(), [
        'property_id' => 'required|integer|exists:properties,id'
    ]);

    if($validator->fails()){
        return response()->json([
            'status'=>false,
            'errors'=>$validator->errors()
        ]);
    }

    $property_id = $request->property_id;

    try{

        // =========================
        // PROPERTY BASIC DETAIL
        // =========================

        $property = DB::selectOne("
            SELECT 
            id,
            title,
            description,
            property_type,
            rent_amount,
            security_deposit,
            owner_id,
            manager_id,
            rooms,
            bathrooms,
            area_sqft,
            city,
            address,
            latitude,
            longitude,
            status
            FROM properties
            WHERE id = ?
        ",[$property_id]);


        // =========================
        // PRIMARY IMAGE
        // =========================

        $primary_image = DB::selectOne("
            SELECT image_url
            FROM property_images
            WHERE property_id = ? AND is_primary = 1
            LIMIT 1
        ",[$property_id]);


        // =========================
        // OTHER IMAGES
        // =========================

        $other_images = DB::select("
            SELECT image_url
            FROM property_images
            WHERE property_id = ? AND is_primary = 0
        ",[$property_id]);


        // =========================
        // PROPERTY AMENITIES
        // =========================

        $amenities = DB::select("
            SELECT a.id, a.name
            FROM property_amenities pa
            JOIN amenities a ON a.id = pa.amenity_id
            WHERE pa.property_id = ?
        ",[$property_id]);


        // =========================
        // CHECK IF ALREADY APPLIED
        // =========================

        $has_applied = false;
        $application_status = null;
        
        if ($request->has('renter_id') && !empty($request->renter_id)) {
            $renter_id = $request->renter_id;
            $appCheck = DB::selectOne("
                SELECT status, bid_status
                FROM rental_applications
                WHERE property_id = ? AND renter_id = ?
                ORDER BY id DESC LIMIT 1
            ", [$property_id, $renter_id]);

            if ($appCheck) {
                $has_applied = true;
                $application_status = $appCheck->status;
            }
        }


        return response()->json([

            'status'=>true,
            'message'=>'Property detail fetched successfully',

            'data'=>[
                'property'=>$property,
                'primary_image'=>$primary_image,
                'other_images'=>$other_images,
                'amenities'=>$amenities,
                'has_applied'=>$has_applied,
                'application_status'=>$application_status
            ]

        ]);

    }catch(\Exception $e){

        return response()->json([
            'status'=>false,
            'message'=>'Error fetching property detail',
            'error'=>$e->getMessage()
        ]);

    }

}

}
