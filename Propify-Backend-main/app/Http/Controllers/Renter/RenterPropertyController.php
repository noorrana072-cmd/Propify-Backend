<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RenterPropertyController extends Controller
{

    // =========================
    // BROWSE PROPERTIES
    // =========================

// public function browseProperties()
// {

//     try{

//         $properties = DB::select("

//             SELECT 
//                 p.id,
//                 p.title,
//                 p.rent_amount,
//                 p.rooms,
//                 p.bathrooms,
//                 p.city,

//                 -- PRIMARY IMAGE
//                 (
//                     SELECT image_url
//                     FROM property_images
//                     WHERE property_id = p.id 
//                     AND is_primary = 1
//                     LIMIT 1
//                 ) as primary_image,

//                 -- OTHER IMAGES
//                 (
//                     SELECT JSON_ARRAYAGG(image_url)
//                     FROM property_images
//                     WHERE property_id = p.id 
//                     AND is_primary = 0
//                 ) as other_images

//             FROM properties p

//             WHERE p.status = 'available'

//             ORDER BY p.id DESC

//         ");

//         return response()->json([
//             'status' => true,
//             'message' => 'Properties fetched successfully',
//             'data' => $properties
//         ]);

//     }catch(\Exception $e){

//         return response()->json([
//             'status'=>false,
//             'message'=>'Error fetching properties',
//             'error'=>$e->getMessage()
//         ]);

//     }

// }
    public function browseProperties()
    {

        try{

            $properties = DB::select("

                SELECT 
                    p.id,
                    p.title,
                    p.rent_amount,
                    p.rooms,
                    p.bathrooms,
                    p.city,
                    p.status,

                    (
                        SELECT image_url
                        FROM property_images
                        WHERE property_id = p.id
                        LIMIT 1
                    ) as image_url

                FROM properties p

                ORDER BY p.id DESC

            ");

            return response()->json([
                'status' => true,
                'message' => 'Properties fetched successfully',
                'data' => $properties
            ]);

        }catch(\Exception $e){

            return response()->json([
                'status'=>false,
                'message'=>'Error fetching properties',
                'error'=>$e->getMessage()
            ]);

        }

    }

}