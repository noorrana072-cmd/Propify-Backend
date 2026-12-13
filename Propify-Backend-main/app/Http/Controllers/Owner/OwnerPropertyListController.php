<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerPropertyListController extends Controller
{

    public function ownerProperties(Request $request)
    {

        // =========================
        // VALIDATION
        // =========================

        $validator = Validator::make($request->all(),[
            'owner_id' => 'required|integer|exists:users,id'
        ]);

        if($validator->fails()){
            return response()->json([
                'status'=>false,
                'errors'=>$validator->errors()
            ]);
        }

        $owner_id = $request->owner_id;

        try{

            // =========================
            // OWNER PROPERTIES
            // =========================

            $properties = DB::select("
            
                SELECT 
                p.id,
                p.title,
                p.description,
                p.rent_amount,
                p.status,
                p.city,

                (
                    SELECT image_url 
                    FROM property_images 
                    WHERE property_id = p.id 
                    LIMIT 1
                ) as image,
                pma.manager_id,
                u.name as manager_name,
                u.phone as manager_phone

                FROM properties p
                LEFT JOIN property_manager_assignments pma ON pma.property_id = p.id AND pma.status = 'accepted'
                LEFT JOIN users u ON u.id = pma.manager_id

                WHERE p.owner_id = ?

                ORDER BY p.id DESC

            ",[$owner_id]);



            return response()->json([
                'status'=>true,
                'message'=>'Owner properties fetched successfully',
                'data'=>$properties
            ]);

        }catch(\Throwable $e){

            return response()->json([
                'status'=>false,
                'message'=>'Error fetching properties',
                'error'=>$e->getMessage()
            ]);

        }

    }

}