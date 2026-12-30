<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\MatchStatus;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentReconciliation;
use App\Domain\Billing\Models\PaymentReconciliationLine;
use App\Support\Money;
use App\Support\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 银行流水对账（老仓 PaymentReconciliationService 移植）。
 *
 * 匹配顺序：流水号精确匹配 → 金额+日期（支付方式唯一次收窄）自动匹配；
 * 三操作：手工 match / ignore / unmatch。system_only = 候选缴费单中未被
 * 任何流水行匹配的（银行漏记或线下收款）。
 */
class ReconciliationService
{
    public function __construct(
        protected SpreadsheetReader $reader,
    ) {}

    /**
     * @return list<string>
     */
    public function templateHeaders(): array
    {
        return ['交易日期', '金额', '流水号', '支付方式', '对方户名', '备注'];
    }

    /**
     * @return list<list<string>>
     */
    public function templateRows(): array
    {
        return [
            $this->templateHeaders(),
            ['2026-10-01', '1000.00', 'WX20261001001', '微信', '张三家长', '示例行可删'],
        ];
    }

    public function import(
        UploadedFile $file,
        string $dateFrom,
        string $dateTo,
        ?string $name,
        ?int $actorId,
    ): PaymentReconciliation {
        $rows = $this->reader->readRows(
            (string) $file->getRealPath(),
            $file->getClientOriginalExtension(),
        );

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => '文件为空或无法解析',
            ]);
        }

        // 上方已保证 $rows 非空，array_shift 必得表头行
        $headers = array_map(fn ($value) => trim((string) $value), array_shift($rows));
        $parsedLines = [];
        $rowNumber = 0;

        foreach ($rows as $row) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $rowNumber++;
            $parsed = $this->parseRow($headers, $row);

            if ($parsed['amount'] === null || $parsed['line_date'] === null) {
                throw ValidationException::withMessages([
                    'file' => "第 {$rowNumber} 行缺少交易日期或金额",
                ]);
            }

            $parsedLines[] = [
                'row_number' => $rowNumber,
                'line_date' => $parsed['line_date'],
                'amount' => $parsed['amount'],
                'transaction_no' => $parsed['transaction_no'],
                'payment_method' => $parsed['payment_method'],
                'counterparty' => $parsed['counterparty'],
                'remark' => $parsed['remark'],
            ];
        }

        if ($parsedLines === []) {
            throw ValidationException::withMessages([
                'file' => '未解析到有效流水行',
            ]);
        }

        return DB::transaction(function () use ($file, $dateFrom, $dateTo, $name, $actorId, $parsedLines) {
            $reconciliation = PaymentReconciliation::query()->create([
                'name' => $name ?: ($dateFrom.' 至 '.$dateTo.' 对账'),
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'source_filename' => $file->getClientOriginalName(),
                'imported_by' => $actorId,
                'line_count' => count($parsedLines),
                'bank_total' => array_reduce(
                    $parsedLines,
                    fn (float $sum, array $line) => Money::add($sum, $line['amount']),
                    0.0,
                ),
            ]);

            foreach ($parsedLines as $line) {
                PaymentReconciliationLine::query()->create([
                    ...$line,
                    'payment_reconciliation_id' => $reconciliation->id,
                    'match_status' => MatchStatus::Unmatched->value,
                ]);
            }

            $this->autoMatch($reconciliation);

            return $reconciliation->fresh(['lines', 'importer']);
        });
    }

    public function autoMatch(PaymentReconciliation $reconciliation): void
    {
        $lines = $reconciliation->lines()
            ->where('match_status', MatchStatus::Unmatched->value)
            ->orderBy('row_number')
            ->get();

        $candidates = $this->candidatePayments(
            $reconciliation->date_from->format('Y-m-d'),
            $reconciliation->date_to->format('Y-m-d'),
        );

        $usedPaymentIds = $reconciliation->lines()
            ->whereNotNull('payment_id')
            ->pluck('payment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $byTxn = $candidates
            ->filter(fn (Payment $payment) => filled($payment->transaction_no))
            ->keyBy(fn (Payment $payment) => $this->normalizeTxn((string) $payment->transaction_no));

        foreach ($lines as $line) {
            $payment = null;
            $note = null;

            $txn = $this->normalizeTxn((string) ($line->transaction_no ?? ''));
            if ($txn !== '' && $byTxn->has($txn)) {
                $candidate = $byTxn->get($txn);
                if (! in_array((int) $candidate->id, $usedPaymentIds, true)) {
                    $payment = $candidate;
                    $note = '流水号自动匹配';
                }
            }

            if ($payment === null) {
                $payment = $this->matchByAmountDateMethod($line, $candidates, $usedPaymentIds);
                if ($payment !== null) {
                    $note = '金额+日期自动匹配';
                }
            }

            if ($payment === null) {
                continue;
            }

            $this->applyMatch($line, $payment, $note);
            $usedPaymentIds[] = (int) $payment->id;

            if (filled($line->transaction_no) && blank($payment->transaction_no)) {
                $payment->forceFill([
                    'transaction_no' => $this->normalizeTxn((string) $line->transaction_no),
                ])->save();
            }
        }

        $this->refreshSummary($reconciliation);
    }

    public function matchLine(
        PaymentReconciliationLine $line,
        Payment $payment,
        ?string $note = null,
    ): PaymentReconciliationLine {
        if ($line->match_status === MatchStatus::Matched) {
            throw ValidationException::withMessages([
                'payment_id' => '该流水已匹配，请先取消匹配',
            ]);
        }

        $taken = PaymentReconciliationLine::query()
            ->where('payment_reconciliation_id', $line->payment_reconciliation_id)
            ->where('payment_id', $payment->id)
            ->where('id', '!=', $line->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'payment_id' => '该缴费单已在本批次中匹配到其他流水',
            ]);
        }

        if (! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
            throw ValidationException::withMessages([
                'payment_id' => '只能匹配已缴费或已退费的缴费单',
            ]);
        }

        return DB::transaction(function () use ($line, $payment, $note) {
            $this->applyMatch($line, $payment, $note ?: '手工匹配');

            if (filled($line->transaction_no) && blank($payment->transaction_no)) {
                $payment->forceFill([
                    'transaction_no' => $this->normalizeTxn((string) $line->transaction_no),
                ])->save();
            }

            $this->refreshSummary($line->reconciliation);

            return $line->fresh(['payment.student']);
        });
    }

    public function ignoreLine(PaymentReconciliationLine $line, ?string $note = null): PaymentReconciliationLine
    {
        return DB::transaction(function () use ($line, $note) {
            $line->update([
                'match_status' => MatchStatus::Ignored->value,
                'payment_id' => null,
                'matched_amount' => null,
                'match_note' => $note ?: '手工忽略',
            ]);

            $this->refreshSummary($line->reconciliation);

            return $line->fresh();
        });
    }

    public function unmatchLine(PaymentReconciliationLine $line): PaymentReconciliationLine
    {
        return DB::transaction(function () use ($line) {
            $line->update([
                'match_status' => MatchStatus::Unmatched->value,
                'payment_id' => null,
                'matched_amount' => null,
                'match_note' => null,
            ]);

            $this->refreshSummary($line->reconciliation);

            return $line->fresh();
        });
    }

    /**
     * 候选缴费单中未被任何流水行匹配的（银行漏记或线下收款）。
     *
     * @return Collection<int, array{payment_id: int, student_name: string, amount: float, payment_date: string, payment_method: string, payment_method_label: string, transaction_no: string|null, status: string}>
     */
    public function systemOnlyPayments(PaymentReconciliation $reconciliation): Collection
    {
        $matchedIds = $reconciliation->lines()
            ->whereNotNull('payment_id')
            ->pluck('payment_id')
            ->all();

        return $this->candidatePayments(
            $reconciliation->date_from->format('Y-m-d'),
            $reconciliation->date_to->format('Y-m-d'),
        )
            ->reject(fn (Payment $payment) => in_array($payment->id, $matchedIds, true))
            ->values()
            ->map(fn (Payment $payment) => [
                'payment_id' => $payment->id,
                'student_name' => $payment->student->name ?? '—',
                'amount' => (float) $payment->final_amount,
                'payment_date' => $payment->payment_date->format('Y-m-d'),
                'payment_method' => $payment->payment_method->value,
                'payment_method_label' => $payment->payment_method->label(),
                'transaction_no' => $payment->transaction_no,
                'status' => $payment->status->value,
            ]);
    }

    public function refreshSummary(PaymentReconciliation $reconciliation): void
    {
        $reconciliation->refresh();

        $lines = $reconciliation->lines()->get();
        $matched = $lines->where('match_status', MatchStatus::Matched);
        $unmatched = $lines->where('match_status', MatchStatus::Unmatched);
        $ignored = $lines->where('match_status', MatchStatus::Ignored);

        $reconciliation->update([
            'line_count' => $lines->count(),
            'matched_count' => $matched->count(),
            'unmatched_count' => $unmatched->count(),
            'ignored_count' => $ignored->count(),
            'system_only_count' => $this->systemOnlyPayments($reconciliation)->count(),
            'bank_total' => $lines->sum(fn (PaymentReconciliationLine $line) => (float) $line->amount),
            'matched_total' => $matched->sum(fn (PaymentReconciliationLine $line) => (float) ($line->matched_amount ?? $line->amount)),
        ]);
    }

    /**
     * @return Collection<int, Payment>
     */
    private function candidatePayments(string $dateFrom, string $dateTo): Collection
    {
        return Payment::query()
            ->with('student:id,name')
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->whereDate('payment_date', '>=', $dateFrom)
            ->whereDate('payment_date', '<=', $dateTo)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
    }

    private function applyMatch(
        PaymentReconciliationLine $line,
        Payment $payment,
        ?string $note,
    ): void {
        $line->update([
            'match_status' => MatchStatus::Matched->value,
            'payment_id' => $payment->id,
            'matched_amount' => $payment->final_amount,
            'match_note' => $note,
        ]);
    }

    /**
     * 金额+日期命中池唯一才自动匹配；支付方式只用于收窄歧义（唯一次优先）。
     *
     * @param  Collection<int, Payment>  $candidates
     * @param  array<int, int>  $usedPaymentIds
     */
    private function matchByAmountDateMethod(
        PaymentReconciliationLine $line,
        Collection $candidates,
        array $usedPaymentIds,
    ): ?Payment {
        $amount = Money::of($line->amount);
        $date = $line->line_date->format('Y-m-d');
        $method = $line->payment_method;

        $pool = $candidates->filter(function (Payment $payment) use ($usedPaymentIds, $amount, $date) {
            if (in_array((int) $payment->id, $usedPaymentIds, true)) {
                return false;
            }

            return Money::of($payment->final_amount) === $amount
                && $payment->payment_date->format('Y-m-d') === $date;
        });

        if ($method) {
            $withMethod = $pool->filter(fn (Payment $payment) => $payment->payment_method->value === $method);
            if ($withMethod->count() === 1) {
                return $withMethod->first();
            }
            if ($withMethod->isNotEmpty()) {
                $pool = $withMethod;
            }
        }

        return $pool->count() === 1 ? $pool->first() : null;
    }

    /**
     * @param  list<mixed>  $headers
     * @param  list<mixed>  $row
     * @return array{line_date: string|null, amount: float|null, transaction_no: string|null, payment_method: string|null, counterparty: string|null, remark: string|null}
     */
    private function parseRow(array $headers, array $row): array
    {
        $map = $this->headerMap($headers);

        $dateRaw = $this->cell($row, $map, ['交易日期', '日期', 'date', 'payment_date', '记账日期']);
        $amountRaw = $this->cell($row, $map, ['金额', 'amount', '交易金额', '收入金额']);
        $txnRaw = $this->cell($row, $map, ['流水号', '交易号', 'transaction_no', '凭证号', '商户单号']);
        $methodRaw = $this->cell($row, $map, ['支付方式', 'payment_method', '渠道', '方式']);
        $counterparty = $this->cell($row, $map, ['对方户名', '对方', 'counterparty', '付款方']);
        $remark = $this->cell($row, $map, ['备注', 'remark', '摘要', '说明']);

        return [
            'line_date' => $this->parseDate($dateRaw),
            'amount' => $this->parseAmount($amountRaw),
            'transaction_no' => $this->normalizeTxn((string) ($txnRaw ?? '')) ?: null,
            'payment_method' => $this->parseMethod($methodRaw),
            'counterparty' => filled($counterparty) ? mb_substr(trim((string) $counterparty), 0, 100) : null,
            'remark' => filled($remark) ? mb_substr(trim((string) $remark), 0, 200) : null,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function headerMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $key = mb_strtolower(trim($header));
            if ($key !== '') {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    /**
     * @param  list<mixed>  $row
     * @param  array<string, int>  $map
     * @param  list<string>  $aliases
     */
    private function cell(array $row, array $map, array $aliases): mixed
    {
        foreach ($aliases as $alias) {
            $key = mb_strtolower($alias);
            if (array_key_exists($key, $map)) {
                return $row[$map[$key]] ?? null;
            }
        }

        return null;
    }

    /**
     * xlsx 日期单元格读回为 Excel 序列数（数字）；不引 PhpSpreadsheet，手工换算
     * （1900 日期系统：serial 25569 = 1970-01-01。银行导出不使用 1904 系统）。
     */
    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;

            // Excel 序列数区间内按 1900 日期系统换算；否则落入 Carbon 解析
            // （裸数字日期如 20261005 走 Carbon::parse 可得 2026-10-05，老仓同口径）
            if ($serial >= 1 && $serial <= 100000) {
                try {
                    return Carbon::createFromTimestampUTC(($serial - 25569) * 86400)
                        ->format('Y-m-d');
                } catch (\Throwable) {
                    // fall through
                }
            }
        }

        try {
            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = str_replace([',', '¥', '￥', ' '], '', (string) $value);
        if (! is_numeric($normalized)) {
            return null;
        }

        return (float) Money::of($normalized);
    }

    private function parseMethod(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $raw = mb_strtolower(trim((string) $value));
        $aliases = [
            'cash' => PaymentMethod::Cash,
            '现金' => PaymentMethod::Cash,
            'wechat' => PaymentMethod::Wechat,
            '微信' => PaymentMethod::Wechat,
            '微信支付' => PaymentMethod::Wechat,
            'alipay' => PaymentMethod::Alipay,
            '支付宝' => PaymentMethod::Alipay,
            'bank' => PaymentMethod::Bank,
            '银行' => PaymentMethod::Bank,
            '银行转账' => PaymentMethod::Bank,
            '转账' => PaymentMethod::Bank,
        ];

        return ($aliases[$raw] ?? PaymentMethod::tryFrom($raw))?->value;
    }

    private function normalizeTxn(string $value): string
    {
        return trim($value);
    }

    /**
     * @param  list<mixed>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
