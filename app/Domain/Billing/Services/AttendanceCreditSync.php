<?php

namespace App\Domain\Billing\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\AttendanceRecordHistory;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Attendance\Services\SyncsAttendanceConsumption;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Carbon\CarbonImmutable;

/**
 * 考勤 → 课次账真实同步（老仓 StudentCreditService::syncAttendanceConsumption 移植）。
 *
 * 接线 Phase 3 预留点（SyncsAttendanceConsumption 四调用点）：
 * - present / 补入班 makeup → 扣 1 课次（无余额记欠费，透支为负不改 overdue——月缴豁免见 syncEnrollment…）；
 * - leave / 原班展示 makeup → 不扣；此前已扣则记 adjust 冲正（+1）；
 * - 再改回消耗态：删冲正行恢复（unique attendance_id+type 防双扣）；
 * - previousStatus 从考勤历史行推导（新仓 sync(record) 只带终态）。
 */
class AttendanceCreditSync implements SyncsAttendanceConsumption
{
    public function __construct(
        protected CreditLedgerService $credits,
        protected Installments\InstallmentService $installments,
    ) {}

    public function sync(AttendanceRecord $record): void
    {
        /** @var AttendanceStatus|null $previousStatus */
        $previousStatus = AttendanceRecordHistory::query()
            ->where('attendance_record_id', $record->id)
            ->orderByDesc('id')
            ->value('from_status');

        $wasConsuming = $this->statusConsumesCredit($previousStatus?->value, $record);
        $nowConsuming = $this->statusConsumesCredit($record->status->value, $record);

        if ($wasConsuming === $nowConsuming) {
            return;
        }

        $courseClass = CourseClass::query()->findOrFail($record->course_class_id);
        $courseId = (int) $courseClass->course_id;
        $student = Student::query()->lockForUpdate()->findOrFail($record->student_id);

        if ($nowConsuming) {
            $this->consume($record, $student, $courseId);

            return;
        }

        $this->reverse($record, $student, $courseId);
    }

    /**
     * 扣次：先删旧冲正行（改回消耗态）；否则 consume -1（允许透支为负=欠费）。
     */
    protected function consume(AttendanceRecord $record, Student $student, int $courseId): void
    {
        $net = (int) StudentCreditLedger::query()
            ->where('attendance_id', $record->id)
            ->sum('lessons_delta');

        if ($net < 0) {
            return;
        }

        // 此前冲正后再改回消耗态：删冲正行并同步余额（等价锁定实现——
        // 余额行与流水行同减，保持 sum(delta) ≡ balance；不插第二条 consume）
        $adjust = StudentCreditLedger::query()
            ->where('attendance_id', $record->id)
            ->where('type', LedgerType::Adjust)
            ->lockForUpdate()
            ->first();

        if ($adjust !== null) {
            $this->credits->removeLedgerWithBalance($student, $courseId, $adjust);

            $this->credits->syncEnrollmentPaymentStatusAfterBalanceChange(
                $student,
                (int) $record->course_class_id,
                $courseId,
                $this->installments,
            );

            return;
        }

        $hadCredit = $this->credits->balanceFor($student->id, $courseId) > 0;

        // 无余额也可考勤：扣成负余额表示已上课未缴费（欠费）
        $this->credits->applyDelta($student, LedgerType::Consume, -1, $courseId, [
            'courseClassId' => $record->course_class_id,
            'attendanceId' => $record->id,
            'remark' => $hadCredit ? '考勤扣次' : '考勤扣次（无余额，记欠费）',
            'allowNegative' => true,
        ]);

        $this->credits->syncEnrollmentPaymentStatusAfterBalanceChange(
            $student,
            (int) $record->course_class_id,
            $courseId,
            $this->installments,
        );
    }

    /**
     * 冲正：消耗态改请假/未点名 → +1 adjust（预收请假留痕口径）。
     */
    protected function reverse(AttendanceRecord $record, Student $student, int $courseId): void
    {
        $net = (int) StudentCreditLedger::query()
            ->where('attendance_id', $record->id)
            ->sum('lessons_delta');

        if ($net >= 0) {
            return;
        }

        $prepaid = Payment::query()
            ->where('student_id', $student->id)
            ->where('course_class_id', $record->course_class_id)
            ->where('status', PaymentStatus::Paid)
            ->whereIn('billing_mode', ['full', 'lessons'])
            ->whereDate('payment_date', '<=', $record->class_date->toDateString())
            ->exists();

        $this->credits->applyDelta($student, LedgerType::Adjust, 1, $courseId, [
            'courseClassId' => $record->course_class_id,
            'attendanceId' => $record->id,
            'remark' => $prepaid && $record->status === AttendanceStatus::Leave
                ? '预收请假冲正（课次结转）'
                : '考勤状态变更冲正',
            'allowNegative' => true,
        ]);

        $this->credits->syncEnrollmentPaymentStatusAfterBalanceChange(
            $student,
            (int) $record->course_class_id,
            $courseId,
            $this->installments,
        );
    }

    /**
     * 该状态是否消耗课次：present 扣；makeup 只在补入班扣
     * （原班展示行 makeup 不扣——补入班记录才扣一次）。
     */
    protected function statusConsumesCredit(?string $status, AttendanceRecord $record): bool
    {
        if ($status === AttendanceStatus::Present->value) {
            return true;
        }

        if ($status !== AttendanceStatus::Makeup->value) {
            return false;
        }

        $originalDate = $record->class_date->toDateString();

        // 原班展示用的「补课」不计扣次；只在补入班扣一次
        $isOriginalDisplay = MakeupClass::query()
            ->where('student_id', $record->student_id)
            ->where('original_class_id', $record->course_class_id)
            ->where('original_date', '>=', $originalDate)
            ->where('original_date', '<', CarbonImmutable::parse($originalDate)->addDay()->toDateString())
            ->whereIn('status', [MakeupStatus::Pending->value, MakeupStatus::Completed->value])
            ->exists();

        if ($isOriginalDisplay) {
            return false;
        }

        return true;
    }
}
