<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\StudentHealthService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 学员健康度看板（四类预警；admin/staff）。
 */
class StudentHealthController extends Controller
{
    public function __construct(protected StudentHealthService $health) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', OperationLog::class);

        $scope = (string) $request->input('scope', StudentHealthService::SCOPE_DAYS30);

        return Inertia::render('operations/Health/Index', [
            ...$this->health->build($scope),
        ]);
    }
}
