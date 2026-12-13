<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AmenityController extends Controller
{

    // =============================
    // GET ALL AMENITIES
    // =============================

    public function getAmenities()
    {

        try{

            $amenities = DB::select("
                SELECT id, name
                FROM amenities
                ORDER BY id ASC
            ");

            return response()->json([
                'status' => true,
                'message' => 'Amenities fetched successfully',
                'data' => $amenities
            ]);

        }catch(\Exception $e){

            return response()->json([
                'status'=>false,
                'message'=>'Error fetching amenities',
                'error'=>$e->getMessage()
            ]);

        }

    }

}