<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Services\DashboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 待办中心（五类来源汇总视图）。
 */
class TodoController extends Controller
{
    public function __construct(protected DashboardService $dashboard) {}

    public function index(Request $request): Response
    {
        return Inertia::render('operations/Todos/Index', [
            ...$this->dashboard->buildTodoCenter($request->user()),
        ]);
    }
}
