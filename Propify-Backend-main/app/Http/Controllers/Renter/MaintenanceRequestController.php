<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MaintenanceRequestController extends Controller
{
public function submitIssue(Request $request)
{
    // ✅ VALIDATION
    $validator = Validator::make($request->all(), [
        'renter_id'   => 'required',
        'property_id' => 'required',
        'category_id' => 'required',
        'title'       => 'required',
        'description' => 'required',
        'priority'    => 'required|in:low,medium,high',
        'images'      => 'nullable|array',
        'images.*'    => 'image|mimes:jpg,jpeg,png'
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'errors' => $validator->errors()
        ]);
    }

    try {

        // 🔥 GET MANAGER (ONLY ACCEPTED)
        $managerId = DB::table('property_manager_assignments')
            ->where('property_id', $request->property_id)
            ->where('status', 'accepted')
            ->value('manager_id');

        // ❌ Agar manager assign nahi hai
        if (!$managerId) {
            return response()->json([
                'status' => false,
                'message' => 'No manager assigned to this property'
            ]);
        }

        // 🔥 INSERT ISSUE
        $requestId = DB::table('maintenance_requests')->insertGetId([
            'property_id' => $request->property_id,
            'renter_id'   => $request->renter_id,
            'manager_id'  => $managerId, // ✅ AUTO ASSIGNED
            'category_id' => $request->category_id,
            'title'       => $request->title,
            'description' => $request->description,
            'priority'    => $request->priority,
            'status'      => 'open', // ✅ ENUM MATCH
            'created_at'  => now()
        ]);

        // 📸 IMAGE UPLOAD
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {

                $fileName = time() . '_' . rand(1000,9999) . '.' . $image->getClientOriginalExtension();
                $image->move(public_path('uploads/maintenance'), $fileName);

                DB::table('maintenance_photos')->insert([
                    'request_id'  => $requestId,
                    'image_url'   => 'uploads/maintenance/' . $fileName,
                    'uploaded_by' => $request->renter_id,
                    'created_at'  => now()
                ]);
            }
        }

        return response()->json([
            'status' => true,
            'message' => 'Issue reported successfully',
            'request_id' => $requestId,
            'manager_id' => $managerId // 🔥 for debugging / confirmation
        ]);

    } catch (\Exception $e) {

        return response()->json([
            'status' => false,
            'message' => 'Something went wrong',
            'error' => $e->getMessage()
        ]);
    }
}  }