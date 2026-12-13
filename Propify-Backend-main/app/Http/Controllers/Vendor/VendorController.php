<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorController extends Controller
{
    // ─────────────────────────────────────────────
    // API 1 — Vendor Dashboard
    // GET /api/vendor/dashboard
    // Params: vendor_id
    // ─────────────────────────────────────────────
    public function dashboard(Request $request)
    {
        $vendor_id = $request->vendor_id;

        if (!$vendor_id) {
            return response()->json([
                'status'  => false,
                'message' => 'vendor_id required'
            ], 400);
        }

        // ── Stats ──
        $new_jobs = DB::table('vendor_job_assignments')
            ->where('vendor_id', $vendor_id)
            ->where('status', 'pending')
            ->count();

        $in_progress = DB::table('vendor_job_assignments')
            ->where('vendor_id', $vendor_id)
            ->whereIn('status', ['accepted', 'in_progress'])
            ->count();

        $completed = DB::table('vendor_job_assignments')
            ->where('vendor_id', $vendor_id)
            ->where('status', 'completed')
            ->count();

        // ── New Jobs List (pending) ──
        $new_jobs_list = DB::table('vendor_job_assignments as vja')
            ->join('maintenance_requests as mr', 'mr.id', '=', 'vja.request_id')
            ->join('properties as p', 'p.id', '=', 'mr.property_id')
            ->join('users as u', 'u.id', '=', 'mr.renter_id')
            ->leftJoin('maintenance_categories as mc', 'mc.id', '=', 'mr.category_id')
            ->where('vja.vendor_id', $vendor_id)
            ->where('vja.status', 'pending')
            ->select(
                'vja.id as assignment_id',
                'mr.id as request_id',
                'mr.title',
                'mr.priority',
                'mr.description',
                'p.title as property_title',
                'p.address as property_address',
                'p.city',
                'u.name as renter_name',
                'u.phone as renter_phone',
                'mc.name as category',
                'vja.assigned_at'
            )
            ->orderByRaw("FIELD(mr.priority,'high','medium','low')")
            ->get();

        // ── Active Jobs (accepted + in_progress) ──
        $active_jobs_list = DB::table('vendor_job_assignments as vja')
            ->join('maintenance_requests as mr', 'mr.id', '=', 'vja.request_id')
            ->join('properties as p', 'p.id', '=', 'mr.property_id')
            ->join('users as u', 'u.id', '=', 'mr.renter_id')
            ->leftJoin('maintenance_categories as mc', 'mc.id', '=', 'mr.category_id')
            ->where('vja.vendor_id', $vendor_id)
            ->whereIn('vja.status', ['accepted', 'in_progress'])
            ->select(
                'vja.id as assignment_id',
                'vja.status as assignment_status',
                'vja.started_at',
                'mr.id as request_id',
                'mr.title',
                'mr.priority',
                'mr.description',
                'p.title as property_title',
                'p.address as property_address',
                'p.city',
                'u.name as renter_name',
                'mc.name as category',
                'vja.notes'
            )
            ->get();

        return response()->json([
            'status' => true,
            'stats'  => [
                'new_jobs'    => $new_jobs,
                'in_progress' => $in_progress,
                'completed'   => $completed,
            ],
            'new_jobs'    => $new_jobs_list,
            'active_jobs' => $active_jobs_list,
        ]);
    }

    // ─────────────────────────────────────────────
    // API 2 — Accept Job
    // POST /api/vendor/accept-job
    // Body: assignment_id, vendor_id
    // ─────────────────────────────────────────────
    public function acceptJob(Request $request)
    {
        $assignment_id = $request->assignment_id;
        $vendor_id     = $request->vendor_id;

        if (!$assignment_id || !$vendor_id) {
            return response()->json([
                'status'  => false,
                'message' => 'assignment_id and vendor_id required'
            ], 400);
        }

        $assignment = DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->where('vendor_id', $vendor_id)
            ->where('status', 'pending')
            ->first();

        if (!$assignment) {
            return response()->json([
                'status'  => false,
                'message' => 'Assignment not found or already responded'
            ], 404);
        }

        // Accept karo
        DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->update([
                'status'     => 'accepted',
                'started_at' => null, // start tab hoga jab Start Work press kare
            ]);

        // Manager ko notification
        $issue = DB::table('maintenance_requests')
            ->where('id', $assignment->request_id)
            ->first();

        if ($issue && $issue->manager_id) {
            DB::table('notifications')->insert([
                'user_id'    => $issue->manager_id,
                'title'      => 'Vendor Accepted Job',
                'message'    => 'Vendor has accepted the job: ' . $issue->title,
                'type'       => 'job_accepted',
                'is_read'    => 0,
                'created_at' => now(),
            ]);
            
            \App\Helpers\FcmHelper::notifyUser($issue->manager_id, 'Vendor Accepted Job', 'Vendor has accepted the job: ' . $issue->title, 'job_accepted');
        }

        return response()->json([
            'status'  => true,
            'message' => 'Job accepted successfully',
        ]);
    }

    // ─────────────────────────────────────────────
    // API 3 — Decline Job
    // POST /api/vendor/decline-job
    // Body: assignment_id, vendor_id, reason (optional)
    // ─────────────────────────────────────────────
    public function declineJob(Request $request)
    {
        $assignment_id = $request->assignment_id;
        $vendor_id     = $request->vendor_id;
        $reason        = $request->reason ?? null;

        $assignment = DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->where('vendor_id', $vendor_id)
            ->where('status', 'pending')
            ->first();

        if (!$assignment) {
            return response()->json([
                'status'  => false,
                'message' => 'Assignment not found'
            ], 404);
        }

        DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->update([
                'status' => 'declined',
                'notes'  => $reason,
            ]);

        // maintenance back to open
        DB::table('maintenance_requests')
            ->where('id', $assignment->request_id)
            ->update(['status' => 'open']);

        // Manager ko notification
        $issue = DB::table('maintenance_requests')
            ->where('id', $assignment->request_id)
            ->first();

        if ($issue && $issue->manager_id) {
            DB::table('notifications')->insert([
                'user_id'    => $issue->manager_id,
                'title'      => 'Vendor Declined Job',
                'message'    => 'Vendor declined the job: ' . $issue->title . ($reason ? '. Reason: ' . $reason : ''),
                'type'       => 'job_declined',
                'is_read'    => 0,
                'created_at' => now(),
            ]);

            \App\Helpers\FcmHelper::notifyUser($issue->manager_id, 'Vendor Declined Job', 'Vendor declined the job: ' . $issue->title . ($reason ? '. Reason: ' . $reason : ''), 'job_declined');
        }

        return response()->json([
            'status'  => true,
            'message' => 'Job declined',
        ]);
    }

    // ─────────────────────────────────────────────
    // API 4 — Update Job Status (Start / Complete)
    // POST /api/vendor/update-job
    // Body: assignment_id, vendor_id, status, notes (optional)
    // status: in_progress OR completed
    // ─────────────────────────────────────────────
    public function updateJob(Request $request)
    {
        $assignment_id = $request->assignment_id;
        $vendor_id     = $request->vendor_id;
        $status        = $request->status; // in_progress or completed
        $notes         = $request->notes ?? null;

        $allowed = ['in_progress', 'completed'];
        if (!in_array($status, $allowed)) {
            return response()->json([
                'status'  => false,
                'message' => 'Status must be in_progress or completed'
            ], 400);
        }

        $assignment = DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->where('vendor_id', $vendor_id)
            ->first();

        if (!$assignment) {
            return response()->json([
                'status'  => false,
                'message' => 'Assignment not found'
            ], 404);
        }

        $updateData = ['status' => $status, 'notes' => $notes];

        if ($status === 'in_progress') {
            $updateData['started_at'] = now();
        } elseif ($status === 'completed') {
            $updateData['completed_at'] = now();
        }

        DB::table('vendor_job_assignments')
            ->where('id', $assignment_id)
            ->update($updateData);

        // maintenance_requests status update
        $maintenanceStatus = $status === 'completed' ? 'resolved' : 'in_progress';
        DB::table('maintenance_requests')
            ->where('id', $assignment->request_id)
            ->update(['status' => $maintenanceStatus]);

        // Notifications
        $issue = DB::table('maintenance_requests')
            ->where('id', $assignment->request_id)
            ->first();

        if ($issue) {
            if ($status === 'completed') {
                // Renter ko
                DB::table('notifications')->insert([
                    'user_id'    => $issue->renter_id,
                    'title'      => 'Issue Resolved',
                    'message'    => 'Your issue "' . $issue->title . '" has been resolved.',
                    'type'       => 'maintenance_resolved',
                    'is_read'    => 0,
                    'created_at' => now(),
                ]);
                \App\Helpers\FcmHelper::notifyUser($issue->renter_id, 'Issue Resolved', 'Your issue "' . $issue->title . '" has been resolved.', 'maintenance_resolved');

                // Manager ko
                if ($issue->manager_id) {
                    DB::table('notifications')->insert([
                        'user_id'    => $issue->manager_id,
                        'title'      => 'Job Completed',
                        'message'    => 'Vendor completed job: ' . $issue->title,
                        'type'       => 'job_completed',
                        'is_read'    => 0,
                        'created_at' => now(),
                    ]);
                    \App\Helpers\FcmHelper::notifyUser($issue->manager_id, 'Job Completed', 'Vendor completed job: ' . $issue->title, 'job_completed');
                }
            }
        }

        return response()->json([
            'status'  => true,
            'message' => $status === 'completed' ? 'Job marked as completed' : 'Job started',
        ]);
    }

    // ─────────────────────────────────────────────
    // API 5 — Job History
    // GET /api/vendor/job-history
    // Params: vendor_id
    // ─────────────────────────────────────────────
    public function jobHistory(Request $request)
    {
        $vendor_id = $request->vendor_id;

        $history = DB::table('vendor_job_assignments as vja')
            ->join('maintenance_requests as mr', 'mr.id', '=', 'vja.request_id')
            ->join('properties as p', 'p.id', '=', 'mr.property_id')
            ->leftJoin('maintenance_categories as mc', 'mc.id', '=', 'mr.category_id')
            ->where('vja.vendor_id', $vendor_id)
            ->whereIn('vja.status', ['completed', 'declined'])
            ->select(
                'vja.id as assignment_id',
                'vja.status as assignment_status',
                'vja.completed_at',
                'vja.notes',
                'mr.title',
                'mr.priority',
                'p.title as property_title',
                'p.city',
                'mc.name as category',
                'vja.assigned_at'
            )
            ->orderBy('vja.assigned_at', 'desc')
            ->get();

        return response()->json([
            'status'  => true,
            'history' => $history,
        ]);
    }
}