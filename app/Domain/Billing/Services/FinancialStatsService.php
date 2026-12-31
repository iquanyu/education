<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * 财务报表（老仓 FinancialStatisticsService 移植：版本化缓存）。
 *
 * 缓存键 financial-report:v{version}:{role}:{from}:{to}，TTL 5 分钟；
 * 全部资金写操作调用 forgetReportCache() 使版本 +1 失效旧缓存。
 * 统计口径：仅 status=paid 且 payment_method≠carry（结转不是实收）。
 */
class FinancialStatsService
{
    /**
     * @return array{
     *     overview: array<string, float|int>,
     *     monthlyRevenue: list<array{month: string, label: string, revenue: float}>,
     *     paymentMethodStats: list<array{method: string, method_label: string, count: int, total: float, percentage: float}>,
     *     courseRevenueStats: list<array{course_id: int, course_name: string, payment_count: int, total_revenue: float}>,
     *     recentPayments: list<array{id: int, student_name: string, class_name: string, amount: float, payment_method: string, payment_date: string}>,
     *     dailyRevenue: list<array{date: string, label: string, revenue: float}>,
     *     filters: array{date_from: string|null, date_to: string|null}
     * }
     */
    public function getReportData(Request $request): array
    {
        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->string('date_from')->toString())->startOfDay()
            : null;
        $dateTo = $request->filled('date_to')
            ? Carbon::parse($request->string('date_to')->toString())->endOfDay()
            : null;

        $viewer = $request->user();
        $userRole = $viewer?->roleEnum();
        $role = $userRole !== null ? $userRole->value : 'guest';
        $version = (int) Cache::get('financial-report-version', 1);
        $cacheKey = sprintf(
            'financial-report:v%d:%s:%s:%s',
            $version,
            $role,
            $dateFrom?->toDateString() ?? 'all',
            $dateTo?->toDateString() ?? 'all',
        );

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($dateFrom, $dateTo) {
            return [
                'overview' => $this->getOverview($dateFrom, $dateTo),
                'monthlyRevenue' => $this->getMonthlyRevenue(12, $dateFrom, $dateTo),
                'paymentMethodStats' => $this->getPaymentMethodStats($dateFrom, $dateTo),
                'courseRevenueStats' => $this->getCourseRevenueStats(10, $dateFrom, $dateTo),
                'recentPayments' => $this->getRecentPayments(10, $dateFrom, $dateTo),
                'dailyRevenue' => $this->getDailyRevenue(30, $dateFrom, $dateTo),
                'filters' => [
                    'date_from' => $dateFrom?->toDateString(),
                    'date_to' => $dateTo?->toDateString(),
                ],
            ];
        });
    }

    public static function forgetReportCache(): void
    {
        if (! Cache::has('financial-report-version')) {
            Cache::forever('financial-report-version', 1);
        }

        Cache::increment('financial-report-version');
    }

    /**
     * @return array<string, float|int>
     */
    public function getOverview(?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        $paid = $this->paidQuery($dateFrom, $dateTo);

        $totalRevenue = (clone $paid)->sum('final_amount');
        $totalDiscount = (clone $paid)->sum('discount_amount');
        $totalOriginal = (clone $paid)->sum('original_amount');
        $totalPayments = (clone $paid)->count();

        [$todayFrom, $todayTo] = $this->intersectDateWindow(
            today()->startOfDay(),
            today()->endOfDay(),
            $dateFrom,
            $dateTo,
        );
        [$monthFrom, $monthTo] = $this->intersectDateWindow(
            now()->startOfMonth(),
            now()->endOfMonth(),
            $dateFrom,
            $dateTo,
        );

        $todayRevenue = $todayFrom && $todayTo
            ? (clone $this->paidQuery($todayFrom, $todayTo))->sum('final_amount')
            : 0;
        $monthRevenue = $monthFrom && $monthTo
            ? (clone $this->paidQuery($monthFrom, $monthTo))->sum('final_amount')
            : 0;
        $todayPayments = $todayFrom && $todayTo
            ? (clone $this->paidQuery($todayFrom, $todayTo))->count()
            : 0;

        // 退费对冲（payment_refunds 是独立凭证，不在 payments 金额里扣减）
        $totalRefunded = PaymentRefund::query()
            ->when($dateFrom, fn (Builder $query) => $query->where('refund_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $query) => $query->where('refund_date', '<=', $dateTo))
            ->sum('amount');

        return [
            'total_revenue' => round((float) $totalRevenue, 2),
            'total_discount' => round((float) $totalDiscount, 2),
            'total_original' => round((float) $totalOriginal, 2),
            'total_refunded' => round((float) $totalRefunded, 2),
            'net_revenue' => round((float) ($totalRevenue - $totalRefunded), 2),
            'today_revenue' => round((float) $todayRevenue, 2),
            'month_revenue' => round((float) $monthRevenue, 2),
            'total_payments' => $totalPayments,
            'today_payments' => $todayPayments,
        ];
    }

    /**
     * @return list<array{month: string, label: string, revenue: float}>
     */
    public function getMonthlyRevenue(int $months = 12, ?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        $rangeEnd = ($dateTo ?? now())->copy()->endOfMonth();
        $rangeStart = $dateFrom
            ? $dateFrom->copy()->startOfMonth()
            : now()->subMonths($months - 1)->startOfMonth();

        $totals = $this->paidQuery($rangeStart, $rangeEnd)
            ->select('payment_date', 'final_amount')
            ->get()
            ->groupBy(fn (Payment $payment) => $payment->payment_date->format('Y-m'))
            ->map(fn ($group) => round((float) $group->sum('final_amount'), 2));

        $data = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $monthStart = $date->copy()->startOfMonth();
            $monthEnd = $date->copy()->endOfMonth();

            if ($dateFrom && $monthEnd->lt($dateFrom)) {
                continue;
            }
            if ($dateTo && $monthStart->gt($dateTo)) {
                continue;
            }

            $key = $date->format('Y-m');
            $data[] = [
                'month' => $key,
                'label' => $date->format('Y年m月'),
                'revenue' => (float) ($totals[$key] ?? 0),
            ];
        }

        return $data;
    }

    /**
     * @return list<array{method: string, method_label: string, count: int, total: float, percentage: float}>
     */
    public function getPaymentMethodStats(?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        // toBase()：聚合行为 stdClass，payment_method 保持原始串（不走模型 enum cast）
        $stats = $this->paidQuery($dateFrom, $dateTo)
            ->select('payment_method', DB::raw('count(*) as count'), DB::raw('sum(final_amount) as total'))
            ->groupBy('payment_method')
            ->toBase()
            ->get();

        $result = [];
        $total = (float) $stats->sum('total');

        /** @var stdClass $stat */
        foreach ($stats as $stat) {
            $method = PaymentMethod::from((string) $stat->payment_method);
            $statTotal = (float) $stat->total;
            $result[] = [
                'method' => $method->value,
                'method_label' => $method->label(),
                'count' => (int) $stat->count,
                'total' => round($statTotal, 2),
                'percentage' => $total > 0 ? round(($statTotal / $total) * 100, 1) : 0,
            ];
        }

        return $result;
    }

    /**
     * @return list<array{course_id: int, course_name: string, payment_count: int, total_revenue: float}>
     */
    public function getCourseRevenueStats(int $limit = 10, ?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        $stats = $this->paidQuery($dateFrom, $dateTo)
            ->join('course_classes', 'payments.course_class_id', '=', 'course_classes.id')
            ->join('courses', 'course_classes.course_id', '=', 'courses.id')
            ->select(
                'courses.id',
                'courses.name',
                DB::raw('count(*) as payment_count'),
                DB::raw('sum(payments.final_amount) as total_revenue')
            )
            ->groupBy('courses.id', 'courses.name')
            ->orderByDesc('total_revenue')
            ->limit($limit)
            ->toBase()
            ->get();

        $result = [];

        /** @var stdClass $stat */
        foreach ($stats as $stat) {
            $result[] = [
                'course_id' => (int) $stat->id,
                'course_name' => (string) $stat->name,
                'payment_count' => (int) $stat->payment_count,
                'total_revenue' => round((float) $stat->total_revenue, 2),
            ];
        }

        return $result;
    }

    /**
     * @return list<array{id: int, student_name: string, class_name: string, amount: float, payment_method: string, payment_date: string}>
     */
    public function getRecentPayments(int $limit = 10, ?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        $payments = $this->paidQuery($dateFrom, $dateTo)
            ->with(['student:id,name', 'courseClass:id,name'])
            ->orderBy('payment_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return array_values($payments->map(function (Payment $payment) {
            return [
                'id' => $payment->id,
                'student_name' => $payment->student->name ?? '—',
                'class_name' => $payment->courseClass->name ?? '—',
                'amount' => (float) $payment->final_amount,
                'payment_method' => $payment->payment_method->label(),
                'payment_date' => $payment->payment_date->format('Y-m-d'),
            ];
        })->all());
    }

    /**
     * @return list<array{date: string, label: string, revenue: float}>
     */
    public function getDailyRevenue(int $days = 30, ?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): array
    {
        $end = $dateTo?->copy()->startOfDay() ?? now()->startOfDay();
        $start = $dateFrom?->copy()->startOfDay() ?? $end->copy()->subDays($days - 1);

        $totals = $this->paidQuery($start, $end->copy()->endOfDay())
            ->select('payment_date', 'final_amount')
            ->get()
            ->groupBy(fn (Payment $payment) => $payment->payment_date->format('Y-m-d'))
            ->map(fn ($group) => round((float) $group->sum('final_amount'), 2));

        $data = [];

        for ($date = $start->copy(); $date->lte($end); $date = $date->copy()->addDay()) {
            $key = $date->format('Y-m-d');
            $data[] = [
                'date' => $key,
                'label' => $date->format('m-d'),
                'revenue' => (float) ($totals[$key] ?? 0),
            ];
        }

        return $data;
    }

    /**
     * Intersect a calendar window with optional report filters.
     * Returns [null, null] when the intersection is empty.
     *
     * @return array{0: ?CarbonInterface, 1: ?CarbonInterface}
     */
    private function intersectDateWindow(
        CarbonInterface $windowFrom,
        CarbonInterface $windowTo,
        ?CarbonInterface $dateFrom,
        ?CarbonInterface $dateTo,
    ): array {
        $from = $windowFrom->copy()->startOfDay();
        $to = $windowTo->copy()->startOfDay();

        if ($dateFrom !== null && $dateFrom->copy()->startOfDay()->gt($from)) {
            $from = $dateFrom->copy()->startOfDay();
        }

        if ($dateTo !== null && $dateTo->copy()->startOfDay()->lt($to)) {
            $to = $dateTo->copy()->startOfDay();
        }

        if ($from->gt($to)) {
            return [null, null];
        }

        return [$from, $to];
    }

    /**
     * @return Builder<Payment>
     */
    private function paidQuery(?CarbonInterface $dateFrom = null, ?CarbonInterface $dateTo = null): Builder
    {
        return Payment::query()
            ->where('payments.status', PaymentStatus::Paid->value)
            ->where('payments.payment_method', '!=', PaymentMethod::Carry->value)
            ->when($dateFrom, fn (Builder $query) => $query->where('payments.payment_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $query) => $query->where('payments.payment_date', '<=', $dateTo));
    }
}
