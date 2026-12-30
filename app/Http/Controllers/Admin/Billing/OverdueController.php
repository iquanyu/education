<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Query\OverdueQuery;
use App\Domain\Billing\Query\PaymentQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 欠费名单（三口径金额：锚点应收 / 月缴逾期 / |负余额|×单价结算）。
 */
class OverdueController extends Controller
{
    public function __construct(
        protected OverdueQuery $query,
        protected PaymentQuery $payments,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        $filters = [
            'keyword' => $request->input('keyword'),
            'class_ids' => $request->input('class_ids'),
        ];

        return Inertia::render('billing/Overdue/Index', [
            'overdue' => $this->query->overdueStudents($filters),
            'statistics' => $this->query->statistics(),
            'filters' => $request->only(['keyword']),
        ]);
    }
}
