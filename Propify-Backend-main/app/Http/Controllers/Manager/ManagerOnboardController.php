<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManagerOnboardController extends Controller
{
    public function fetchOnboardRenter(Request $request)
    {
        // ✅ Validation (optional filter)
        $validator = Validator::make($request->all(), [
            'property_id' => 'required|exists:properties,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()
            ], 422);
        }

        // ✅ Query
        $query = DB::table('properties as p')
            ->join('rental_applications as ra', 'p.id', '=', 'ra.property_id')
            ->join('users as u', 'ra.renter_id', '=', 'u.id')
            ->where('ra.status', 'approved');

        // ✅ Optional filter
        if ($request->has('property_id')) {
            $query->where('p.id', $request->property_id);
        }

        $data = $query->select(
                // Property
                'p.id as property_id',
                'p.title',
                'p.address',
                'p.city',
                'p.rent_amount',
                'p.security_deposit', // ✅ Added

                // Application
                'ra.id as application_id',
                'ra.move_in_date',
                'ra.monthly_income',
                'ra.occupation',
                'ra.cnic', // ✅ CNIC add

                // User
                'u.id as renter_id',
                'u.name',
                'u.email',
                'u.phone' // ✅ Phone already
            )
            ->latest('ra.created_at')
            ->get();

        if ($data->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No approved renter found'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'total' => $data->count(),
            'data' => $data
        ]);
    }
}