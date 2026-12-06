<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminSystemController extends Controller
{
    public function queueHealth(): JsonResponse
    {
        return response()->json([
            'pending_jobs' => DB::table('jobs')->count(),
            'failed_jobs'  => DB::table('failed_jobs')->count(),
        ]);
    }
}
