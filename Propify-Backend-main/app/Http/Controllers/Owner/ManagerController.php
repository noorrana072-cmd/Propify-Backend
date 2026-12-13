<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerController extends Controller
{

    public function getManagers(Request $request)
    {
        $ownerId = $request->query('owner_id');

        try {

            if ($ownerId) {
                $managers = DB::select("
                    SELECT 
                    id,
                    name,
                    profile_photo
                    FROM users
                    WHERE role LIKE '%manager%'
                    AND id != ?
                    ORDER BY id DESC
                ", [$ownerId]);
            } else {
                $managers = DB::select("
                    SELECT 
                    id,
                    name,
                    profile_photo
                    FROM users
                    WHERE role LIKE '%manager%'
                    ORDER BY id DESC
                ");
            }

            return response()->json([
                "status" => true,
                "data" => $managers
            ]);

        } catch (\Exception $e) {

            return response()->json([
                "status" => false,
                "message" => "Error fetching managers",
                "error" => $e->getMessage()
            ]);

        }

    }

}