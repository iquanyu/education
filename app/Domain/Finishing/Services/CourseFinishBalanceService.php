<?php

namespace App\Domain\Finishing\Services;

use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Billing\Services\FinancialStatsService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 结课余额处置（老仓 CourseFinishBalanceService 移植）：
 * transfer 全额转入目标班（复用 CreditLedgerService.transferCourseBalance，
 * 保留 enrolled_at/confirmed_at）；refund 现金独立凭证（payment_id=null +
 * source_type=course_finish_balance）+ 非现金 recordFinishReduction(Adjust)
 * 冲正，非现金绝不退现金；reconcilePending 对账修复三态（void/resync/manual）。
 *
 * 处置动作只接受 pending（2026-12-30 拍板）。
 */
class CourseFinishBalanceService
{
    public function __construct(
        protected CreditLedgerService $credits,
        protected CourseWriteGuard $writeGuard,
    ) {}

    /**
     * 全额转入目标班级（目标课程须开课中且非本课程；已有报名只重新激活）。
     */
    public function transfer(CourseFinishBalance $balance, int $targetClassId, int $actorId, ?string $note = null): CourseFinishBalance
    {
        return DB::transaction(function () use ($balance, $targetClassId, $actorId, $note): CourseFinishBalance {
            /** @var CourseFinishBalance $locked */
            $locked = CourseFinishBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $this->assertPendingAndUnchanged($locked);
            $targetClass = CourseClass::query()->with('course')->whereKey($targetClassId)->lockForUpdate()->firstOrFail();
            $this->writeGuard->assertClassWritable($targetClass);

            if ($targetClass->course?->status !== CourseStatus::Active || $targetClass->status !== ClassStatus::Active) {
                throw new InvalidArgumentException('只能转入开课中课程的有效班级');
            }

            $student = Student::query()->findOrFail($locked->student_id);
            $sameCourse = (int) $targetClass->course_id === (int) $locked->course_id;

            if ($sameCourse && $locked->level !== CourseFinishBalance::LEVEL_CLASS) {
                throw new InvalidArgumentException('结课余额只能转入其他课程的新班');
            }

            if (! $sameCourse) {
                $moved = $this->credits->transferCourseBalance(
                    $student,
                    (int) $locked->course_id,
                    (int) $targetClass->course_id,
                    (int) $locked->class_id,
                    (int) $targetClass->id,
                    $actorId,
                    '课程结课余额转入',
                );

                if ($moved !== (int) $locked->lessons) {
                    throw new InvalidArgumentException('余额发生变化，本次转入已取消');
                }
            }

            // 同课程下期班（class 级权益）：课次账本就是课程粒度，无需结转；只建报名收口
            $activeTarget = DB::table('enrollments')
                ->where('course_class_id', $targetClass->id)
                ->where('student_id', $student->id)
                ->where('status', EnrollmentStatus::Active->value)
                ->exists();

            if (! $activeTarget) {
                $activeCount = DB::table('enrollments')
                    ->where('course_class_id', $targetClass->id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->count();

                if ($activeCount >= $targetClass->max_students) {
                    throw new InvalidArgumentException('目标班级人数已满');
                }
            }

            $targetEnrollment = DB::table('enrollments')
                ->where('course_class_id', $targetClass->id)
                ->where('student_id', $student->id)
                ->first();

            if ($targetEnrollment) {
                // 已有报名：只重新激活，不改 enrolled_at / confirmed_at，
                // 否则会连带改变课时计算与月缴起算月
                DB::table('enrollments')->where('id', $targetEnrollment->id)->update([
                    'status' => EnrollmentStatus::Active->value,
                    'payment_status' => EnrollmentPaymentStatus::Paid->value,
                    'confirmed_at' => $targetEnrollment->confirmed_at ?? now()->toDateString(),
                    'due_date' => null,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('enrollments')->insert([
                    'course_class_id' => $targetClass->id,
                    'course_id' => $targetClass->course_id,
                    'student_id' => $student->id,
                    'status' => EnrollmentStatus::Active->value,
                    'payment_status' => EnrollmentPaymentStatus::Paid->value,
                    'enrolled_at' => now()->toDateString(),
                    'confirmed_at' => now()->toDateString(),
                    'due_date' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $locked->update([
                'status' => CourseFinishBalance::STATUS_TRANSFERRED,
                'target_course_id' => $targetClass->course_id,
                'target_class_id' => $targetClass->id,
                'handled_at' => now(),
                'handled_by' => $actorId,
                'remark' => $note,
            ]);

            $moved = (int) $locked->lessons;

            OperationLogService::logUpdate(
                OperationLog::MODULE_COURSE,
                "结课余额转入：{$student->name} → {$targetClass->name}（{$moved} 节）",
                $locked,
                ['status' => CourseFinishBalance::STATUS_PENDING],
                ['status' => CourseFinishBalance::STATUS_TRANSFERRED, 'target_class_id' => $targetClass->id],
            );

            return $locked->fresh(['courseClass', 'course']) ?? $locked;
        });
    }

    /**
     * 退费：现金来源合并为一张独立凭证（不挂原单），非现金权益只冲正不出凭证。
     */
    public function refund(
        CourseFinishBalance $balance,
        string $refundMethod,
        string $refundDate,
        int $actorId,
        ?string $remark = null,
    ): ?PaymentRefund {
        if (! in_array($refundMethod, ['cash', 'wechat', 'alipay', 'bank'], true)) {
            throw new InvalidArgumentException('退款方式无效');
        }

        return DB::transaction(function () use ($balance, $refundMethod, $refundDate, $actorId, $remark): ?PaymentRefund {
            /** @var CourseFinishBalance $locked */
            $locked = CourseFinishBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $this->assertPendingAndUnchanged($locked);
            $student = Student::query()->findOrFail($locked->student_id);
            $sourceClass = CourseClass::query()->findOrFail($locked->class_id);
            $lots = collect($locked->source_snapshot ?? [])
                ->sortBy(fn (array $lot): int => (int) ($lot['payment_id'] ?? PHP_INT_MAX))
                ->values();
            $cashLessons = 0;
            $noncashLessons = 0;
            $cashAmount = 0.0;

            foreach ($lots as $lot) {
                $lessons = (int) ($lot['remaining'] ?? 0);

                if ($lessons <= 0) {
                    continue;
                }

                $amount = Money::round((float) ($lot['cash_amount'] ?? 0));
                $isCash = ($lot['source_kind'] ?? null) === 'cash' && $amount > 0;

                if ($isCash) {
                    $payment = Payment::query()->whereKey($lot['payment_id'] ?? 0)->lockForUpdate()->first();

                    if ($payment === null || $payment->status !== PaymentStatus::Paid) {
                        throw new InvalidArgumentException('现金来源缴费单已变化，请核查后再退款');
                    }

                    $cashLessons += $lessons;
                    $cashAmount = Money::add($cashAmount, $amount);
                } else {
                    $noncashLessons += $lessons;
                }
            }

            if ($cashLessons + $noncashLessons !== (int) $locked->lessons) {
                throw new InvalidArgumentException('余额来源与台账课次不一致，已取消处置');
            }

            $refund = null;

            if ($cashLessons > 0) {
                $refund = PaymentRefund::query()->create([
                    'voucher_no' => 'RF-TMP',
                    'payment_id' => null,
                    'source_type' => 'course_finish_balance',
                    'course_finish_balance_id' => $locked->id,
                    'student_id' => $student->id,
                    'course_class_id' => $locked->class_id,
                    'course_id' => $locked->course_id,
                    'amount' => $cashAmount,
                    'refundable_lessons' => $cashLessons,
                    'consumed_lessons' => 0,
                    'refund_method' => $refundMethod,
                    'refund_date' => $refundDate,
                    'remove_from_class' => false,
                    'remark' => trim('课程结课余额退费 '.($remark ?? '')),
                    'created_by' => $actorId,
                ]);
                $refund->forceFill(['voucher_no' => PaymentRefund::makeVoucherNo((int) $refund->id)])->save();
            }

            $voucherNo = $refund !== null ? $refund->voucher_no : '';

            foreach ($lots as $lot) {
                $lessons = (int) ($lot['remaining'] ?? 0);

                if ($lessons <= 0) {
                    continue;
                }

                $isCash = ($lot['source_kind'] ?? null) === 'cash' && Money::round((float) ($lot['cash_amount'] ?? 0)) > 0;

                $this->credits->recordFinishReduction(
                    $student,
                    $sourceClass,
                    $lessons,
                    $isCash ? LedgerType::Refund : LedgerType::Adjust,
                    $isCash ? (int) $lot['payment_id'] : null,
                    (int) $lot['ledger_id'],
                    $actorId,
                    $isCash ? "课程结课退款：{$voucherNo}" : '课程结课非现金权益冲正',
                );
            }

            $locked->update([
                'status' => CourseFinishBalance::STATUS_REFUNDED,
                'refund_id' => $refund?->id,
                'handled_at' => now(),
                'handled_by' => $actorId,
                'remark' => $remark,
            ]);

            OperationLogService::logUpdate(
                OperationLog::MODULE_COURSE,
                "结课余额退费：{$student->name}（现金 {$cashLessons} 节 ¥{$cashAmount}，非现金 {$noncashLessons} 节冲正）",
                $locked,
                ['status' => CourseFinishBalance::STATUS_PENDING],
                ['status' => CourseFinishBalance::STATUS_REFUNDED, 'refund_id' => $refund?->id],
            );
            FinancialStatsService::forgetReportCache();

            return $refund?->fresh() ?? $refund;
        });
    }

    /**
     * 对账修复：结课后余额发生变动、导致 pending 台账既不能转入也不能退费的记录。
     *
     * - 当前余额 ≤ 0：台账作废（void），留痕关闭
     * - 当前余额 > 0 且流水可完整解释：按当前流水重算台账（resync），恢复可处置状态
     * - 其余：仅报告，需人工核查（manual）
     *
     * @return list<array{balance_id: int, student_id: int, student_name: string, course_id: int, course_name: string, ledger_lessons: int, current_balance: int, action: string, detail: string}>
     */
    public function reconcilePending(bool $apply = false, ?int $courseId = null): array
    {
        $query = CourseFinishBalance::query()
            ->with(['student:id,name', 'course:id,name'])
            ->where('status', CourseFinishBalance::STATUS_PENDING)
            ->orderBy('id');

        if ($courseId !== null) {
            $query->where('course_id', $courseId);
        }

        $results = [];

        foreach ($query->get() as $balance) {
            $student = $balance->student;

            if ($student === null) {
                continue;
            }

            $current = $this->credits->balanceFor($student->id, (int) $balance->course_id);
            $ledgerLessons = (int) $balance->lessons;

            if ($current === $ledgerLessons) {
                continue;
            }

            $lots = [];
            $action = 'manual';
            $detail = "当前余额 {$current} 节，流水明细无法完整解释，需人工核查";

            if ($current <= 0) {
                $action = 'void';
                $detail = "当前余额 {$current} 节，已无可处置余额";
            } else {
                $lots = $this->credits->remainingCreditLots($student, (int) $balance->course_id, $apply);
                $lotTotal = array_sum(array_column($lots, 'remaining'));

                if ($lotTotal === $current) {
                    $action = 'resync';
                    $detail = "余额由 {$ledgerLessons} 节变为 {$current} 节，按当前流水重算台账";
                } else {
                    $detail = "当前余额 {$current} 节，流水明细仅 {$lotTotal} 节，需人工核查";
                }
            }

            if ($apply && $action !== 'manual') {
                DB::transaction(function () use ($balance, $current, $lots, $action, $detail): void {
                    /** @var CourseFinishBalance $locked */
                    $locked = CourseFinishBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();

                    if ($locked->status !== CourseFinishBalance::STATUS_PENDING) {
                        return;
                    }

                    $note = trim('对账修复：'.$detail.($locked->remark ? '；原备注：'.$locked->remark : ''));

                    if ($action === 'void') {
                        $locked->update([
                            'status' => CourseFinishBalance::STATUS_VOID,
                            'handled_at' => now(),
                            'remark' => $note,
                        ]);
                    } else {
                        $cashLessons = (int) array_sum(array_column(
                            array_filter($lots, fn (array $lot): bool => $lot['source_kind'] === 'cash'),
                            'remaining',
                        ));

                        $locked->update([
                            'lessons' => $current,
                            'cash_lessons' => $cashLessons,
                            'noncash_lessons' => $current - $cashLessons,
                            'cash_amount' => Money::round((float) array_sum(array_column($lots, 'cash_amount'))),
                            'source_snapshot' => $lots,
                            'remark' => $note,
                        ]);
                        $this->credits->freezeCreditLotExpiry($lots);
                    }

                    OperationLogService::logUpdate(
                        OperationLog::MODULE_COURSE,
                        "结课余额台账对账修复（{$action}）：{$balance->student?->name}；{$detail}",
                        $locked,
                        ['lessons' => $balance->lessons, 'status' => $balance->status],
                        ['lessons' => $locked->lessons, 'status' => $locked->status],
                    );
                });
            }

            $results[] = [
                'balance_id' => (int) $balance->id,
                'student_id' => (int) $balance->student_id,
                'student_name' => (string) $student->name,
                'course_id' => (int) $balance->course_id,
                'course_name' => (string) $balance->course?->name,
                'ledger_lessons' => $ledgerLessons,
                'current_balance' => $current,
                'action' => $action,
                'detail' => $detail,
            ];
        }

        return $results;
    }

    /**
     * 处置前提：pending + 归属已结课（course 级看课程 / class 级看班级）+ 当前余额与台账一致。
     */
    protected function assertPendingAndUnchanged(CourseFinishBalance $balance): void
    {
        if ($balance->status !== CourseFinishBalance::STATUS_PENDING) {
            throw new InvalidArgumentException('该余额已处理，不能重复操作');
        }

        if ($balance->level === CourseFinishBalance::LEVEL_CLASS) {
            $classStatus = CourseClass::query()->whereKey($balance->class_id)->value('status');
            $classStatusValue = $classStatus instanceof ClassStatus ? $classStatus->value : $classStatus;

            if ($classStatusValue !== ClassStatus::Finished->value) {
                throw new InvalidArgumentException('班级尚未结课，不能处置结课余额');
            }
        } else {
            $courseStatus = Course::query()->whereKey($balance->course_id)->value('status');
            $statusValue = $courseStatus instanceof CourseStatus ? $courseStatus->value : $courseStatus;

            if ($statusValue !== CourseStatus::Finished->value) {
                throw new InvalidArgumentException('课程尚未结课，不能处置结课余额');
            }
        }

        $student = Student::query()->findOrFail($balance->student_id);
        $current = $this->credits->balanceFor($student->id, (int) $balance->course_id);

        if ($current !== (int) $balance->lessons) {
            throw new InvalidArgumentException('当前课次余额与结课台账不一致，请先核查流水');
        }
    }
}
