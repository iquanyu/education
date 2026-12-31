<?php

use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Communication\Services\ClassReminderService;
use App\Domain\Examination\Services\AcademicTermService;
use App\Domain\Finishing\Services\CourseFinishBalanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * 月缴逾期日调度（老仓 payments:sync-installment-overdue）：
 * 过期待付期先按到课结算再标逾期。
 */
Artisan::command('payments:sync-installment-overdue', function (InstallmentService $installments) {
    $count = $installments->syncOverdueStatuses();
    $this->info("已同步月缴逾期状态：{$count} 期。");
})->purpose('Sync overdue status for past-due pending monthly installments')->dailyAt('01:00');

/**
 * 缺流水修复（老仓 students:repair-attendance-credits）：
 * 为缺少扣次流水的出勤/补课记录补记课次消耗（经 sync 接口，幂等）。
 */
Artisan::command('students:repair-attendance-credits {--dry-run : 仅预览，不写库} {--student= : 仅处理指定学员 ID}', function (SyncsAttendanceConsumption $creditSync, CreditLedgerService $credits) {
    $dryRun = (bool) $this->option('dry-run');
    $studentId = $this->option('student') !== null ? (int) $this->option('student') : null;

    $query = AttendanceRecord::query()
        ->with(['student:id,name', 'courseClass:id,course_id'])
        ->whereIn('status', ['present', 'makeup'])
        ->whereNotExists(function ($sub): void {
            $sub->select(DB::raw(1))
                ->from('student_credit_ledgers')
                ->whereColumn('student_credit_ledgers.attendance_id', 'attendance_records.id')
                ->where('student_credit_ledgers.type', 'consume');
        })
        ->orderBy('id');

    if ($studentId !== null) {
        $query->where('student_id', $studentId);
    }

    $repaired = 0;
    /** @var array<string, int> 预览时按学员+课程累计推演余额 */
    $projectedCreditByCourse = [];

    $query->chunkById(100, function ($records) use ($creditSync, $credits, $dryRun, &$repaired, &$projectedCreditByCourse): void {
        foreach ($records as $record) {
            $courseId = (int) ($record->courseClass->course_id ?? 0);

            if ($courseId <= 0) {
                $this->warn("考勤 #{$record->id} 缺少课程，已跳过");

                continue;
            }

            if ($dryRun) {
                $key = $record->student_id.'|'.$courseId;

                if (! array_key_exists($key, $projectedCreditByCourse)) {
                    $projectedCreditByCourse[$key] = $credits->balanceFor($record->student_id, $courseId);
                }
                $before = $projectedCreditByCourse[$key];
                $after = $before - 1;
                $projectedCreditByCourse[$key] = $after;
                $this->line(sprintf(
                    '[预览] 学员 #%d %s | 考勤 #%d %s | 余额 %d → %d',
                    $record->student_id,
                    $record->student->name ?? '-',
                    $record->id,
                    $record->status->value,
                    $before,
                    $after,
                ));
                $repaired++;

                continue;
            }

            $creditSync->sync($record);

            $repaired++;
            $this->line(sprintf(
                '已修复：学员 #%d %s | 考勤 #%d | 课程余额现为 %d',
                $record->student_id,
                $record->student->name ?? '-',
                $record->id,
                $credits->balanceFor($record->student_id, $courseId),
            ));
        }
    });

    $mode = $dryRun ? '（预览）' : '';
    $this->info("修复完成{$mode}：处理 {$repaired} 条缺流水出勤（每人每条出勤扣 1 次）");
})->purpose('Repair missing lesson-credit consumption ledgers for attendance records');

/**
 * 过期核销（老仓 credits:expire-stale）。
 */
Artisan::command('credits:expire-stale {--date= : 按该日（Y-m-d）判断过期，默认今天}', function (CreditLedgerService $credits) {
    $date = $this->option('date');
    $asOf = is_string($date) && filled($date) ? Carbon::parse($date) : null;

    $result = $credits->expireDueCredits($asOf);

    $this->info(sprintf(
        '过期核销完成：%d 笔来源流水，共 %d 课次',
        $result['expired_lots'],
        $result['expired_lessons'],
    ));
})->purpose('Expire stale purchased lesson credits past their validity window');

/**
 * 冲正补录（老仓 credits:reverse-opening）：写 adjust 负向流水并同步报名缴费状态。
 * （改记购买课次走 OpeningCreditController 线上入口，不在命令内重复实现）
 */
Artisan::command('credits:reverse-opening {--ledger= : 补录流水 ID} {--dry-run : 仅预览，不写库}', function (CreditLedgerService $credits) {
    $dryRun = (bool) $this->option('dry-run');
    $openingId = $this->option('ledger') !== null ? (int) $this->option('ledger') : null;

    $query = StudentCreditLedger::query()
        ->where('type', LedgerType::Opening->value)
        ->where('lessons_delta', '>', 0)
        ->orderBy('id');

    if ($openingId !== null) {
        $query->whereKey($openingId);
    }

    $openings = $query->get();

    if ($openings->isEmpty()) {
        $this->warn('没有可冲正的补录流水');

        return;
    }

    $ok = 0;
    $skipped = 0;

    foreach ($openings as $opening) {
        if ($credits->openingHasBeenReversed($opening)) {
            $this->warn("跳过 #{$opening->id}（已冲正）");
            $skipped++;

            continue;
        }

        $lessons = (int) $opening->lessons_delta;
        $balanceBefore = $credits->balanceFor((int) $opening->student_id, (int) $opening->course_id);

        $this->line(sprintf(
            '补录 #%d | 学员 #%d | 课程 #%d | +%d 节 | 备注 %s | 余额 %d → %d',
            $opening->id,
            $opening->student_id,
            $opening->course_id,
            $lessons,
            $opening->remark !== null && $opening->remark !== '' ? $opening->remark : '-',
            $balanceBefore,
            $balanceBefore - $lessons,
        ));

        if ($dryRun) {
            $ok++;

            continue;
        }

        $credits->reverseOpening($opening);
        $ok++;
    }

    $this->info("冲正完成：{$ok} 笔，跳过 {$skipped} 笔。");
})->purpose('Reverse opening credit ledgers with adjust entries');

/**
 * 课前提醒（老仓 classes:send-reminders，站内信口径——无微信外发）：
 * 明日有课提醒 + 当日 2 小时内开课提醒；content 内嵌去重标记幂等。
 * 发送与去重逻辑在 ClassReminderService（console.php 顶层函数会因
 * Pest 重复 include 报 Cannot redeclare，不可在文件顶层声明函数）。
 */
Artisan::command('classes:send-reminders', function (ClassReminderService $reminders) {
    $sent = $reminders->sendDueReminders();

    $this->info("已发送 {$sent} 条课前提醒");
})->purpose('Send in-app class reminders for tomorrow and classes starting within 2 hours')
    ->hourly()
    ->withoutOverlapping();

/**
 * 结课余额对账修复（老仓 course-finish:reconcile-balances）：
 * 结课后余额变动导致无法处置的 pending 台账可重算（resync）或作废（void）。
 */
Artisan::command('course-finish:reconcile-balances {--apply : 实际写库修复（默认仅预览）} {--course= : 仅处理指定课程 ID}', function (CourseFinishBalanceService $balances) {
    $apply = (bool) $this->option('apply');
    $courseId = $this->option('course') !== null ? (int) $this->option('course') : null;

    $rows = $balances->reconcilePending($apply, $courseId);

    if ($rows === []) {
        $this->info('所有待处理台账与当前余额一致，无需修复');

        return;
    }

    $this->table(
        ['台账ID', '学员', '课程', '台账课次', '当前余额', '处理', '说明'],
        array_map(fn (array $row): array => [
            $row['balance_id'],
            $row['student_name'],
            $row['course_name'],
            $row['ledger_lessons'],
            $row['current_balance'],
            $row['action'],
            $row['detail'],
        ], $rows),
    );

    $manual = array_filter($rows, fn (array $row): bool => $row['action'] === 'manual');

    if (! $apply) {
        $this->warn('当前为预览模式，未写库；确认无误后加 --apply 执行修复');
    } else {
        $this->info('已修复 '.count(array_filter($rows, fn (array $row): bool => $row['action'] !== 'manual')).' 条台账');
    }

    if ($manual !== []) {
        $this->warn('有 '.count($manual).' 条需人工核查流水后再处理');
    }
})->purpose('Reconcile pending course-finish balances that drifted after finishing');

/**
 * 学期默认考试（老仓 exams:ensure-defaults）：
 * 确保本学年每学期有一场期中 + 一场期末（月考/其他保持手工创建；幂等）。
 */
Artisan::command('exams:ensure-defaults {--year= : 学年起点（如 2026，9 月起算）}', function (AcademicTermService $terms) {
    $year = $this->option('year');
    $created = $terms->ensureDefaultTermExams(
        $year !== null && $year !== '' ? (int) $year : null,
    );

    if ($created > 0) {
        $this->info("已创建 {$created} 场默认期中/期末考试");
    } else {
        $this->info('本学年默认期中/期末考试已齐全');
    }
})->purpose('Ensure default midterm/final exams exist for the academic year')->dailyAt('01:10');
