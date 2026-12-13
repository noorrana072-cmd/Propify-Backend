<?php

namespace App\Http\Controllers\Renter;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaintenanceCategoryController extends Controller
{
    public function getMaintenanceCategories()
    {
        $categories = DB::table('maintenance_categories')
            ->select('id', 'name')
            ->orderBy('id', 'asc')
            ->get();

        if ($categories->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => 'No categories found'
            ]);
        }

        return response()->json([
            'status' => true,
            'categories' => $categories
        ]);
    }
}