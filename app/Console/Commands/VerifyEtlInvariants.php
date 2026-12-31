<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 三不变量对账（重构方案 §2.6：全绿才算过；差异非零退出码非 0，供切换演练判定）。
 *
 * 口径（老新逐笔对碰 + 新库内部复式）：
 * ① 缴费：老/新 payments 逐笔金额一致 + payment_refunds 凭证金额一致；
 * ② 课次：每学员×课程 sum(ledgers.lessons_delta) ≡ student_course_credits.lesson_credit；
 * ③ 考勤：老/新逐班记录条数 + 各状态计数一致。
 */
class VerifyEtlInvariants extends Command
{
    protected $signature = 'etl:verify-invariants';

    protected $description = 'Verify three ETL invariants (payments / credit ledgers / attendance)';

    public function handle(): int
    {
        $failures = 0;

        $failures += $this->verifyPayments();
        $failures += $this->verifyCreditLedgers();
        $failures += $this->verifyAttendance();

        if ($failures > 0) {
            $this->error("对账失败：{$failures} 项差异未清零，不得切换");

            return self::FAILURE;
        }

        $this->info('三不变量对账全绿，可进入切换演练');

        return self::SUCCESS;
    }

    protected function verifyPayments(): int
    {
        $this->info('① 缴费逐笔对账');

        $failures = 0;

        // 逐笔：老/新 payments 按 id 对 final_amount + status
        $oldRows = DB::connection('legacy')->table('payments')->get(['id', 'final_amount', 'status']);
        foreach ($oldRows as $old) {
            $new = DB::table('payments')->where('id', $old->id)->first(['final_amount', 'status']);
            if ($new === null) {
                $this->line("  ✗ payments#{$old->id} 新库缺失");
                $failures++;

                continue;
            }
            if ((float) $new->final_amount !== (float) $old->final_amount) {
                $this->line("  ✗ payments#{$old->id} 金额不符：老 {$old->final_amount} / 新 {$new->final_amount}");
                $failures++;
            }
            if ((string) $new->status !== (string) $old->status) {
                $this->line("  ✗ payments#{$old->id} 状态不符：老 {$old->status} / 新 {$new->status}");
                $failures++;
            }
        }

        $oldCount = $oldRows->count();
        $newCount = DB::table('payments')->count();
        if ($oldCount !== $newCount) {
            $this->line("  ✗ payments 行数不符：老 {$oldCount} / 新 {$newCount}");
            $failures++;
        }

        // 退费凭证逐笔
        $oldRefunds = DB::connection('legacy')->table('payment_refunds')->get(['id', 'amount']);
        foreach ($oldRefunds as $old) {
            $new = DB::table('payment_refunds')->where('id', $old->id)->value('amount');
            if ($new === null) {
                $this->line("  ✗ payment_refunds#{$old->id} 新库缺失");
                $failures++;

                continue;
            }
            if ((float) $new !== (float) $old->amount) {
                $this->line("  ✗ payment_refunds#{$old->id} 金额不符：老 {$old->amount} / 新 {$new}");
                $failures++;
            }
        }

        if ($oldRefunds->count() !== DB::table('payment_refunds')->count()) {
            $this->line('  ✗ payment_refunds 行数不符');
            $failures++;
        }

        $this->line($failures === 0 ? '  ✓ 缴费/退款分毫不差' : "  —— {$failures} 项差异");

        return $failures;
    }

    protected function verifyCreditLedgers(): int
    {
        $this->info('② 课次复式对账：每学员×课程 Σ流水 ≡ 余额');

        $failures = 0;

        $credits = DB::table('student_course_credits')->get(['student_id', 'course_id', 'lesson_credit']);

        foreach ($credits as $credit) {
            $sum = (int) DB::table('student_credit_ledgers')
                ->where('student_id', $credit->student_id)
                ->where('course_id', $credit->course_id)
                ->sum('lessons_delta');

            if ($sum !== (int) $credit->lesson_credit) {
                $this->line("  ✗ 学员#{$credit->student_id} 课程#{$credit->course_id}：流水合计 {$sum} ≠ 余额 {$credit->lesson_credit}");
                $failures++;
            }
        }

        // 反向：有流水无余额行的学员×课程（余额表缺失即账不平）
        $ledgerPairs = DB::table('student_credit_ledgers')
            ->select('student_id', 'course_id', DB::raw('SUM(lessons_delta) as total'))
            ->groupBy('student_id', 'course_id')
            ->get();
        $creditPairs = $credits->mapWithKeys(fn ($row): array => [$row->student_id.'-'.$row->course_id => true]);

        foreach ($ledgerPairs as $pair) {
            if (! $creditPairs->has($pair->student_id.'-'.$pair->course_id) && (int) $pair->total !== 0) {
                $this->line("  ✗ 学员#{$pair->student_id} 课程#{$pair->course_id}：有流水合计 {$pair->total} 但无余额行");
                $failures++;
            }
        }

        $this->line($failures === 0 ? '  ✓ 复式平衡' : "  —— {$failures} 项差异");

        return $failures;
    }

    protected function verifyAttendance(): int
    {
        $this->info('③ 考勤逐班对账');

        $failures = 0;

        $oldRows = DB::connection('legacy')->table('attendance_records')
            ->select('course_class_id', 'status', DB::raw('COUNT(*) as count'))
            ->groupBy('course_class_id', 'status')
            ->get();

        $newRows = DB::table('attendance_records')
            ->select('course_class_id', 'status', DB::raw('COUNT(*) as count'))
            ->groupBy('course_class_id', 'status')
            ->get();

        $oldMap = [];
        foreach ($oldRows as $row) {
            $oldMap[$row->course_class_id.'|'.$row->status] = (int) $row->count;
        }
        $newMap = [];
        foreach ($newRows as $row) {
            $newMap[$row->course_class_id.'|'.$row->status] = (int) $row->count;
        }

        foreach ($oldMap as $key => $count) {
            $newCount = $newMap[$key] ?? 0;
            if ($newCount !== $count) {
                $this->line("  ✗ {$key}：老 {$count} / 新 {$newCount}");
                $failures++;
            }
        }
        foreach ($newMap as $key => $count) {
            if (! array_key_exists($key, $oldMap) && $count > 0) {
                $this->line("  ✗ {$key}：新库多出 {$count} 条");
                $failures++;
            }
        }

        $this->line($failures === 0 ? '  ✓ 逐班逐状态计数一致' : "  —— {$failures} 项差异");

        return $failures;
    }
}
