<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * 课次账写侧（老仓 StudentCreditService 计费核心移植）。
 *
 * 复式不变量（资金红线）：student_course_credits.lesson_credit ≡
 * sum(student_credit_ledgers.lessons_delta)。一切余额变动必经 applyDelta
 * （唯一写入口；等价锁定实现也必须锁行后同步余额）。
 */
class CreditLedgerService
{
    /**
     * 课次余额变动唯一写入口（事务 + 学员行锁 + 余额行锁 + 流水）。
     *
     * 仅负向且余额穿负且未 allowNegative 时拒绝；正向入账即使仍为负
     * （月缴先上课后缴费）也允许。
     *
     * @param  array{courseClassId?: int|null, paymentId?: int|null, attendanceId?: int|null, remark?: string|null, createdBy?: int|null, allowNegative?: bool, expiresAt?: string|null, sourceLedgerId?: int|null}  $context
     */
    public function applyDelta(
        Student $student,
        LedgerType $type,
        int $lessonsDelta,
        int $courseId,
        array $context = [],
    ): StudentCreditLedger {
        return DB::transaction(function () use ($student, $type, $lessonsDelta, $courseId, $context): StudentCreditLedger {
            Student::query()->lockForUpdate()->findOrFail($student->id);
            $lockedCredit = $this->lockCourseCredit($student->id, $courseId);
            $next = $lockedCredit->lesson_credit + $lessonsDelta;

            $allowNegative = $context['allowNegative'] ?? false;

            if ($lessonsDelta < 0 && $next < 0 && ! $allowNegative) {
                throw new \InvalidArgumentException("学员【{$student->name}】本课课次不足");
            }

            $lockedCredit->update(['lesson_credit' => $next]);

            return StudentCreditLedger::query()->create([
                'student_id' => $student->id,
                'course_id' => $courseId,
                'course_class_id' => $context['courseClassId'] ?? null,
                'payment_id' => $context['paymentId'] ?? null,
                'attendance_id' => $context['attendanceId'] ?? null,
                'type' => $type,
                'lessons_delta' => $lessonsDelta,
                'remark' => $context['remark'] ?? null,
                'expires_at' => $context['expiresAt'] ?? null,
                'source_ledger_id' => $context['sourceLedgerId'] ?? null,
                'created_by' => $context['createdBy'] ?? null,
            ]);
        });
    }

    /**
     * 学员某课程当前余额（负数 = 欠课）。
     */
    public function balanceFor(int $studentId, int $courseId): int
    {
        return (int) (StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->value('lesson_credit') ?? 0);
    }

    /**
     * 锁定余额行（不存在则插 0 值行再锁——保证后续 update 不空转）。
     */
    protected function lockCourseCredit(int $studentId, int $courseId): StudentCourseCredit
    {
        $credit = StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->lockForUpdate()
            ->first();

        if ($credit !== null) {
            return $credit;
        }

        StudentCourseCredit::query()->create([
            'student_id' => $studentId,
            'course_id' => $courseId,
            'lesson_credit' => 0,
        ]);

        return StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * 学员全部课程余额合计（健康度/展示用）。
     */
    public function totalBalanceFor(int $studentId): int
    {
        return (int) StudentCourseCredit::query()
            ->where('student_id', $studentId)
            ->sum('lesson_credit');
    }

    /**
     * 同学员同班已 paid 且未退净覆盖的课次合计（二次加收红线：
     * 不允许把整段课表重算成再收一整个包）。
     */
    public function alreadyCoveredLessons(int $studentId, int $courseClassId): int
    {
        return (int) Payment::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $courseClassId)
            ->where('status', PaymentStatus::Paid)
            ->sum('lessons_purchased');
    }

    /**
     * 报名视角的课时范围（老仓 packageLessonsForEnrollment）：
     * package_lessons = min(课程固定包 − 报名日前节数, 报名日后剩余课表)；
     * 固定包 ≤ 0 时退化为整个课表长度；多排超出固定包的课不收费。
     *
     * @return array{package_lessons: int, package_cap: int, skipped_before_enroll: int, remaining_from_enroll: int}
     */
    public function packageLessonsForEnrollment(CourseClass $courseClass, ?CarbonInterface $enrolledAt = null): array
    {
        $courseClass->loadMissing('course:id,total_lessons');
        $classDates = $courseClass->class_dates ?? [];
        $packageCap = (int) ($courseClass->course?->total_lessons ?? 0);

        if ($packageCap <= 0) {
            $packageCap = count($classDates);
        }

        if ($classDates === []) {
            return [
                'package_lessons' => max(0, $packageCap),
                'package_cap' => max(0, $packageCap),
                'skipped_before_enroll' => 0,
                'remaining_from_enroll' => 0,
            ];
        }

        $enrolledDate = $enrolledAt?->format('Y-m-d');

        if ($enrolledDate === null) {
            $skipped = 0;
            $remaining = count($classDates);
        } else {
            $skipped = count(array_filter($classDates, fn (string $date) => $date < $enrolledDate));
            $remaining = count(array_filter($classDates, fn (string $date) => $date >= $enrolledDate));
        }

        $afterSkip = max(0, $packageCap - $skipped);

        return [
            'package_lessons' => min($afterSkip, $remaining),
            'package_cap' => $packageCap,
            'skipped_before_enroll' => $skipped,
            'remaining_from_enroll' => $remaining,
        ];
    }

    /**
     * 入账有效期（credit_validity_months = 0 则永不过期）。
     */
    public function defaultExpiresAt(): ?string
    {
        $months = (int) config('edu.credit_validity_months');

        if ($months <= 0) {
            return null;
        }

        return today()->addMonthsNoOverflow($months)->toDateString();
    }
}
