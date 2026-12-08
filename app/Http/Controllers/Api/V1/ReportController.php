<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Support\UsageReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function usage(Request $request)
    {
        Gate::authorize('reports.view');
        $days = max(1, min((int) $request->query('days', 30), 365));

        return ApiResponse::ok(UsageReport::build($days));
    }
}
