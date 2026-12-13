<?php
namespace App\Http\Controllers\Manager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerMaintenanceController extends Controller
{
    // 1. LIST API
    public function getList(Request $request)
    {
        $manager_id = $request->manager_id;
        $status = $request->status;

        $query = DB::table('maintenance_requests')
            ->join('users', 'users.id', '=', 'maintenance_requests.renter_id')
            ->join('properties', 'properties.id', '=', 'maintenance_requests.property_id')
            ->join('maintenance_categories', 'maintenance_categories.id', '=', 'maintenance_requests.category_id')
            ->leftJoin('vendor_job_assignments', function ($join) {
                $join->on('vendor_job_assignments.request_id', '=', 'maintenance_requests.id')
                     ->whereIn('vendor_job_assignments.status', ['pending', 'accepted', 'in_progress', 'completed']);
            })
            ->leftJoin('users as vendor_user', 'vendor_user.id', '=', 'vendor_job_assignments.vendor_id')
            ->where('maintenance_requests.manager_id', $manager_id)
            ->select(
                'maintenance_requests.id',
                'maintenance_requests.title',
                'maintenance_requests.priority',
                'maintenance_requests.status',
                'users.name as renter_name',
                'properties.title as property_title',
                'maintenance_categories.name as category',
                'vendor_user.name as vendor_name'
            )
            ->orderBy('vendor_job_assignments.assigned_at', 'desc');

        if ($status) {
            $query->where('maintenance_requests.status', $status);
        }

        $data = $query->get();

        return response()->json([
            "status" => true,
            "data" => $data
        ]);
    }

    // 2. DETAIL API
    public function getDetail(Request $request)
    {
        $request_id = $request->request_id;

        $data = DB::table('maintenance_requests')
            ->join('users', 'users.id', '=', 'maintenance_requests.renter_id')
            ->join('properties', 'properties.id', '=', 'maintenance_requests.property_id')
            ->join('maintenance_categories', 'maintenance_categories.id', '=', 'maintenance_requests.category_id')
            ->where('maintenance_requests.id', $request_id)
            ->select(
                'maintenance_requests.*',
                'users.name as renter_name',
                'users.phone as renter_phone',
                'properties.title as property_title',
                'maintenance_categories.name as category'
            )
            ->first();

        $photos = DB::table('maintenance_photos')
            ->where('request_id', $request_id)
            ->pluck('image_url');

        return response()->json([
            "status" => true,
            "data" => $data,
            "photos" => $photos
        ]);
    }

    // 3. UPDATE STATUS API
    public function updateStatus(Request $request)
    {
        $request->validate([
            'request_id' => 'required|exists:maintenance_requests,id',
            'status'     => 'required|in:open,in_progress,resolved',
            'manager_id' => 'required|exists:users,id'
        ]);

        DB::table('maintenance_requests')
            ->where('id', $request->request_id)
            ->update([
                'status'       => $request->status,
                'manager_note' => $request->manager_note,
                'updated_at'   => now()
            ]);

        // Renter ko notification agar resolved
        if ($request->status === 'resolved') {
            $issue = DB::table('maintenance_requests')
                ->where('id', $request->request_id)
                ->first();
            if ($issue) {
                DB::table('notifications')->insert([
                    'user_id'    => $issue->renter_id,
                    'title'      => 'Issue Resolved',
                    'message'    => 'Your issue "' . $issue->title . '" has been resolved.',
                    'type'       => 'maintenance_resolved',
                    'is_read'    => 0,
                    'created_at' => now(),
                ]);
                \App\Helpers\FcmHelper::notifyUser($issue->renter_id, 'Issue Resolved', 'Your issue "' . $issue->title . '" has been resolved.', 'maintenance_resolved');

            }
        }

        return response()->json([
            "status"  => true,
            "message" => "Status updated successfully"
        ]);
    }

    // ✅ 4. VENDORS LIST — approved vendors
    // GET /api/manager/vendors
    public function vendorsList(Request $request)
    {
        $vendors = DB::table('users')
            ->where('role', 'vendor')
            ->where('vendor_status', 'approved')
            ->where('status', 'active')
            ->select('id as vendor_id', 'name', 'phone', 'email', 'profile_photo')
            ->get();

        $data = [];
        foreach ($vendors as $v) {
            $activeJobs = DB::table('vendor_job_assignments')
                ->where('vendor_id', $v->vendor_id)
                ->whereIn('status', ['accepted', 'in_progress'])
                ->count();

            $completedJobs = DB::table('vendor_job_assignments')
                ->where('vendor_id', $v->vendor_id)
                ->where('status', 'completed')
                ->count();

            $data[] = [
                'vendor_id'      => $v->vendor_id,
                'name'           => $v->name,
                'phone'          => $v->phone,
                'email'          => $v->email,
                'photo'          => $v->profile_photo ? asset('storage/' . $v->profile_photo) : null,
                'active_jobs'    => $activeJobs,
                'completed_jobs' => $completedJobs,
                'available'      => $activeJobs < 3,
            ];
        }

        return response()->json([
            'status'  => true,
            'vendors' => $data,
        ]);
    }

    // ✅ 5. ASSIGN VENDOR
    // POST /api/manager/assign-vendor
    // Body: request_id, vendor_id, manager_id
    public function assignVendor(Request $request)
    {
        $request_id = $request->request_id;
        $vendor_id  = $request->vendor_id;
        $manager_id = $request->manager_id;

        if (!$request_id || !$vendor_id || !$manager_id) {
            return response()->json([
                'status'  => false,
                'message' => 'request_id, vendor_id, manager_id required'
            ], 400);
        }

        $issue = DB::table('maintenance_requests')
            ->where('id', $request_id)
            ->where('manager_id', $manager_id)
            ->first();

        if (!$issue) {
            return response()->json([
                'status'  => false,
                'message' => 'Issue not found or unauthorized'
            ], 404);
        }

        $vendor = DB::table('users')
            ->where('id', $vendor_id)
            ->where('role', 'vendor')
            ->first();

        if (!$vendor) {
            return response()->json([
                'status'  => false,
                'message' => 'Vendor not found'
            ], 404);
        }

        // Purana assignment cancel
        DB::table('vendor_job_assignments')
            ->where('request_id', $request_id)
            ->whereIn('status', ['pending', 'accepted'])
            ->update(['status' => 'declined']);

        // Naya assignment
        $assignment_id = DB::table('vendor_job_assignments')->insertGetId([
            'request_id'  => $request_id,
            'vendor_id'   => $vendor_id,
            'assigned_by' => $manager_id,
            'status'      => 'pending',
            'assigned_at' => now(),
        ]);

        // Maintenance status update
        DB::table('maintenance_requests')
            ->where('id', $request_id)
            ->update(['status' => 'in_progress']);

        // Vendor ko notification
        DB::table('notifications')->insert([
            'user_id'    => $vendor_id,
            'title'      => 'New Job Assigned',
            'message'    => 'You have a new job: ' . $issue->title,
            'type'       => 'job_assigned',
            'is_read'    => 0,
            'created_at' => now(),
        ]);
        \App\Helpers\FcmHelper::notifyUser($vendor_id, 'New Job Assigned', 'You have a new job: ' . $issue->title, 'job_assigned');


        // Renter ko notification
        DB::table('notifications')->insert([
            'user_id'    => $issue->renter_id,
            'title'      => 'Maintenance Update',
            'message'    => 'A vendor has been assigned to your issue: ' . $issue->title,
            'type'       => 'maintenance_update',
            'is_read'    => 0,
            'created_at' => now(),
        ]);
        \App\Helpers\FcmHelper::notifyUser($issue->renter_id, 'Maintenance Update', 'A vendor has been assigned to your issue: ' . $issue->title, 'maintenance_update');


        return response()->json([
            'status'        => true,
            'message'       => 'Vendor assigned successfully',
            'assignment_id' => $assignment_id,
            'vendor_name'   => $vendor->name,
            'issue_title'   => $issue->title,
        ]);
    }
}