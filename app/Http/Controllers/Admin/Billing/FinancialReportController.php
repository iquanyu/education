<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 财务报表（版本化缓存 + 日期窗口筛选；teacher 只读摘要不在本页——本页仅运营）。
 */
class FinancialReportController extends Controller
{
    public function __construct(
        protected FinancialStatsService $stats,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        return Inertia::render(
            'billing/FinancialReports/Index',
            $this->stats->getReportData($request),
        );
    }
}
