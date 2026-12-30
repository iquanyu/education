<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\StudentInsightsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 学员洞察（矩阵/渠道/关系图；admin/staff）。
 */
class StudentInsightsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', OperationLog::class);

        $service = new StudentInsightsService($request->user());

        return Inertia::render('operations/Insights/Index',
            $service->build($request),
        );
    }
}
