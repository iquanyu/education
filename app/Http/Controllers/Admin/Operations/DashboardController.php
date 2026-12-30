<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Services\DashboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 仪表盘（占位页实装：老仓 Dashboard 页行为）。
 */
class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboard) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Dashboard', [
            'dashboard' => $this->dashboard->build($request->user()),
        ]);
    }
}
