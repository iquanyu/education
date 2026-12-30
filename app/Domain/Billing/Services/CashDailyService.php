<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * 收费日报（老仓 CashDailyReportService + CashDailyReportExport 合并移植）。
 *
 * 红线：课次结转（carry）不计今日实收、单列展示便于对账；退款明细中
 * payment_id 为空 = 结课余额退款（Phase 7 台账），标签区分于退原单。
 */
class CashDailyService
{
    /**
     * @return array{
     *     date: string,
     *     summary: array{payment_count: int, payment_total: float, refund_count: int, refund_total: float, net_total: float, carry_count: int, carry_total: float},
     *     by_method: list<array{method: string, method_label: string, count: int, total: float, percentage: float}>,
     *     by_cashier: list<array{cashier_id: int|null, cashier_name: string, count: int, total: float}>,
     *     payments: list<array{id: int, student_name: string, class_name: string, amount: float, payment_method: string, payment_method_label: string, transaction_no: string|null, cashier_name: string, created_at: string|null}>,
     *     carry_payments: list<array{id: int, student_name: string, class_name: string, amount: float, payment_method: string, payment_method_label: string, transaction_no: string|null, cashier_name: string, created_at: string|null}>,
     *     refunds: list<array{id: int, voucher_no: string, payment_id: int|null, student_name: string, amount: float, refund_method: string, refund_method_label: string, cashier_name: string}>,
     *     cashiers: list<array{id: int, name: string}>
     * }
     */
    public function build(string $date, ?int $cashierId = null): array
    {
        $allPayments = Payment::query()
            ->with(['student:id,name', 'courseClass:id,name', 'creator:id,name'])
            ->where('status', PaymentStatus::Paid->value)
            ->whereDate('payment_date', $date)
            ->when($cashierId, fn ($query) => $query->where('created_by', $cashierId))
            ->orderBy('id')
            ->get();

        // 课次结转不计今日现金实收，单独列出便于对账
        $payments = $allPayments->where(fn (Payment $payment) => $payment->payment_method !== PaymentMethod::Carry)->values();
        $carryPayments = $allPayments->where(fn (Payment $payment) => $payment->payment_method === PaymentMethod::Carry)->values();

        $refunds = PaymentRefund::query()
            ->with(['student:id,name', 'creator:id,name'])
            ->whereDate('refund_date', $date)
            ->when($cashierId, fn ($query) => $query->where('created_by', $cashierId))
            ->orderBy('id')
            ->get();

        $paymentTotal = $payments->sum(fn (Payment $payment) => (float) $payment->final_amount);
        $refundTotal = $refunds->sum(fn (PaymentRefund $refund) => (float) $refund->amount);
        $carryTotal = $carryPayments->sum(fn (Payment $payment) => (float) $payment->final_amount);

        return [
            'date' => $date,
            'summary' => [
                'payment_count' => $payments->count(),
                'payment_total' => round((float) $paymentTotal, 2),
                'refund_count' => $refunds->count(),
                'refund_total' => round((float) $refundTotal, 2),
                'net_total' => Money::subtract($paymentTotal, $refundTotal),
                'carry_count' => $carryPayments->count(),
                'carry_total' => round((float) $carryTotal, 2),
            ],
            'by_method' => $this->groupByMethod($payments),
            'by_cashier' => $this->groupByCashier($payments),
            'payments' => array_values($payments->map(fn (Payment $payment) => $this->mapPaymentRow($payment))->all()),
            'carry_payments' => array_values($carryPayments->map(fn (Payment $payment) => $this->mapPaymentRow($payment))->all()),
            'refunds' => array_values($refunds->map(fn (PaymentRefund $refund) => [
                'id' => $refund->id,
                'voucher_no' => $refund->voucher_no,
                'payment_id' => $refund->payment_id,
                'student_name' => $refund->student->name ?? '—',
                'amount' => (float) $refund->amount,
                'refund_method' => $refund->refund_method->value,
                'refund_method_label' => $refund->refund_method->label(),
                'cashier_name' => $refund->creator->name ?? '未记录',
            ])->all()),
            'cashiers' => $this->cashierOptions($date),
        ];
    }

    /**
     * 收费日报导出（openspout 流式 xlsx；老仓 maatwebsite 版口径一致）。
     *
     * @return string xlsx 二进制
     */
    public function exportXlsx(string $date, ?int $cashierId = null): string
    {
        $report = $this->build($date, $cashierId);

        $table = [];
        $table[] = ['编号/凭证', '学员/项', '班级/说明', '金额', '方式', '收银员'];

        $table[] = ['【汇总】', '', '', '', '', ''];
        $table[] = [
            '收款笔数',
            $report['summary']['payment_count'],
            '收款合计',
            $report['summary']['payment_total'],
            '退款合计',
            $report['summary']['refund_total'],
        ];
        $table[] = [
            '净收',
            $report['summary']['net_total'],
            '',
            '',
            '',
            '',
        ];

        if ($report['by_method'] !== []) {
            $table[] = ['', '', '', '', '', ''];
            $table[] = ['【支付方式】', '', '', '', '', ''];
            foreach ($report['by_method'] as $method) {
                $table[] = [
                    $method['method_label'],
                    $method['count'],
                    $method['total'],
                    $method['percentage'].'%',
                    '',
                    '',
                ];
            }
        }

        $table[] = ['', '', '', '', '', ''];
        $table[] = ['【收款明细】', '', '', '', '', ''];
        foreach ($report['payments'] as $payment) {
            $table[] = [
                '#'.$payment['id'],
                $payment['student_name'],
                $payment['class_name'],
                $payment['amount'],
                $payment['payment_method_label'],
                $payment['cashier_name'],
            ];
        }

        if ($report['carry_payments'] !== []) {
            $table[] = ['', '', '', '', '', ''];
            $table[] = ['【课次结转（不计实收）】', '', '', '', '', ''];
            foreach ($report['carry_payments'] as $payment) {
                $table[] = [
                    '#'.$payment['id'],
                    $payment['student_name'],
                    $payment['class_name'],
                    $payment['amount'],
                    $payment['payment_method_label'],
                    $payment['cashier_name'],
                ];
            }
        }

        if ($report['refunds'] !== []) {
            $table[] = ['', '', '', '', '', ''];
            $table[] = ['【退款明细】', '', '', '', '', ''];
            foreach ($report['refunds'] as $refund) {
                $table[] = [
                    $refund['voucher_no'],
                    $refund['student_name'],
                    $refund['payment_id'] !== null ? '退原单#'.$refund['payment_id'] : '结课余额退款',
                    $refund['amount'],
                    $refund['refund_method_label'],
                    $refund['cashier_name'],
                ];
            }
        }

        return $this->buildXlsx($table);
    }

    /**
     * @return array{id: int, student_name: string, class_name: string, amount: float, payment_method: string, payment_method_label: string, transaction_no: string|null, cashier_name: string, created_at: string|null}
     */
    private function mapPaymentRow(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'student_name' => $payment->student->name ?? '—',
            'class_name' => $payment->courseClass->name ?? '—',
            'amount' => (float) $payment->final_amount,
            'payment_method' => $payment->payment_method->value,
            'payment_method_label' => $payment->payment_method->label(),
            'transaction_no' => $payment->transaction_no,
            'cashier_name' => $payment->creator->name ?? '未记录',
            'created_at' => $payment->created_at?->format('H:i'),
        ];
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{method: string, method_label: string, count: int, total: float, percentage: float}>
     */
    private function groupByMethod(Collection $payments): array
    {
        $total = (float) $payments->sum(fn (Payment $payment) => (float) $payment->final_amount);

        $rows = $payments
            ->groupBy(fn (Payment $payment) => $payment->payment_method->value)
            ->map(function (Collection $group, string $method) use ($total) {
                $amount = (float) $group->sum(fn (Payment $payment) => (float) $payment->final_amount);

                return [
                    'method' => $method,
                    'method_label' => PaymentMethod::from($method)->label(),
                    'count' => $group->count(),
                    'total' => round($amount, 2),
                    'percentage' => $total > 0 ? round(($amount / $total) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('total')
            ->values();

        return array_values($rows->all());
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{cashier_id: int|null, cashier_name: string, count: int, total: float}>
     */
    private function groupByCashier(Collection $payments): array
    {
        $rows = $payments
            ->groupBy(fn (Payment $payment) => $payment->created_by ?? 0)
            ->map(function (Collection $group) {
                /** @var Payment $first */
                $first = $group->first();

                return [
                    'cashier_id' => $first->created_by ? (int) $first->created_by : null,
                    'cashier_name' => $first->creator->name ?? '未记录',
                    'count' => $group->count(),
                    'total' => round((float) $group->sum(fn (Payment $payment) => (float) $payment->final_amount), 2),
                ];
            })
            ->sortByDesc('total')
            ->values();

        return array_values($rows->all());
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function cashierOptions(string $date): array
    {
        $paymentCashierIds = Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->whereDate('payment_date', $date)
            ->whereNotNull('created_by')
            ->distinct()
            ->pluck('created_by');

        $refundCashierIds = PaymentRefund::query()
            ->whereDate('refund_date', $date)
            ->whereNotNull('created_by')
            ->distinct()
            ->pluck('created_by');

        $ids = $paymentCashierIds->merge($refundCashierIds)->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return array_values(User::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->all());
    }

    /**
     * @param  list<list<string|int|float>>  $table  首行为表头
     */
    private function buildXlsx(array $table): string
    {
        $writer = new Writer;

        $tmp = tempnam(sys_get_temp_dir(), 'edu-export-').'.xlsx';
        $writer->openToFile($tmp);

        $headerStyle = (new Style)->setFontBold();

        foreach ($table as $i => $row) {
            $writer->addRow(Row::fromValues($row, $i === 0 ? $headerStyle : null));
        }

        $writer->close();

        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }
}
