<?php

namespace App\Domain\Billing\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Enrollment\Query\EnrollmentQuery;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * 报价引擎（老仓 anchorQuote/settlementQuote 移植——三口径唯一计算入口，
 * 禁止出现第二套报价逻辑）。
 *
 * 口径（计费口径.md §2）：
 * - 收费锚点日 D = payment_date；
 * - 过去窗口：出勤 ∪ 原班日已完成补课 → past_attended；请假 → leave_before
 *   （不计费）；未点名 → unmarked_past（并入未来预收，不是请假！）；
 * - 未来窗口：课表日 ≥ D；
 * - billable = max(0, gross − credit_pos − already_covered)；
 * - 课时范围 = 课表从报名日起的前 package_lessons 节（固定包封顶，多排不收费）。
 */
class QuotingService
{
    public function __construct(
        protected CreditLedgerService $credits,
        protected EnrollmentQuery $enrollments,
    ) {}

    /**
     * 锚点日一次缴清报价。
     *
     * @return array{
     *     past_attended: int, leave_before: int, unmarked_past: int, future_sched: int,
     *     gross_lessons: int, credit_pos: int, already_covered: int,
     *     billable_lessons: int, lessons_credited: int,
     *     package_lessons: int, package_cap: int, list_lessons: int,
     *     list_amount: float, original_amount: float, unit_price: float,
     *     anchor_date: string, enrolled_at: string|null
     * }
     */
    public function anchorQuote(
        Student|int $student,
        CourseClass $courseClass,
        CarbonInterface|string $anchorDate,
        ?float $unitPrice = null,
        bool $useLessonCredit = true,
        ?int $alreadyCoveredOverride = null,
    ): array {
        $studentId = $student instanceof Student ? (int) $student->id : (int) $student;
        $courseClass->loadMissing('course:id,total_lessons,lesson_price');

        $anchor = $anchorDate instanceof CarbonInterface
            ? $anchorDate->format('Y-m-d')
            : $anchorDate;

        $enrolledAt = $this->enrollments->enrolledAtFor($courseClass, $studentId);
        $enrolledDate = $enrolledAt?->format('Y-m-d');

        $package = $this->credits->packageLessonsForEnrollment($courseClass, $enrolledAt);
        $packageCap = (int) $package['package_cap'];
        $packageLessons = (int) $package['package_lessons'];

        $classDates = $courseClass->class_dates ?? [];
        $fromEnroll = $enrolledDate === null
            ? $classDates
            : array_values(array_filter($classDates, fn (string $date) => $date >= $enrolledDate));
        $scoped = array_slice($fromEnroll, 0, max(0, $packageLessons));

        $attendanceByDate = [];
        $completedMakeupSet = [];

        if ($scoped !== []) {
            $scopeStart = $scoped[0];
            $scopeEnd = $scoped[array_key_last($scoped)];

            $attendanceByDate = AttendanceRecord::query()
                ->where('student_id', $studentId)
                ->where('course_class_id', $courseClass->id)
                ->whereDate('class_date', '>=', $scopeStart)
                ->whereDate('class_date', '<=', $scopeEnd)
                ->get(['class_date', 'status'])
                ->mapWithKeys(fn (AttendanceRecord $row): array => [
                    $row->class_date->toDateString() => $row->status,
                ])
                ->all();

            $completedMakeupSet = array_fill_keys(
                MakeupClass::query()
                    ->where('student_id', $studentId)
                    ->where('original_class_id', $courseClass->id)
                    ->where('status', MakeupStatus::Completed)
                    ->whereDate('original_date', '>=', $scopeStart)
                    ->whereDate('original_date', '<=', $scopeEnd)
                    ->get(['original_date'])
                    ->map(fn (MakeupClass $row): string => $row->original_date->toDateString())
                    ->all(),
                true,
            );
        }

        $pastAttended = 0;
        $leaveBefore = 0;
        $unmarkedPast = 0;
        $futureSched = 0;

        foreach ($scoped as $date) {
            $status = $attendanceByDate[$date] ?? null;

            if ($date < $anchor) {
                if ($status === AttendanceStatus::Present
                    || $status === AttendanceStatus::Makeup
                    || isset($completedMakeupSet[$date])
                ) {
                    $pastAttended++;
                } elseif ($status === AttendanceStatus::Leave) {
                    $leaveBefore++;
                } else {
                    $unmarkedPast++;
                }
            } else {
                $futureSched++;
            }
        }

        $gross = $pastAttended + $unmarkedPast + $futureSched;
        $courseId = (int) $courseClass->course_id;
        $creditPos = $useLessonCredit
            ? max(0, $this->credits->balanceFor($studentId, $courseId))
            : 0;
        $alreadyCovered = $alreadyCoveredOverride !== null
            ? max(0, $alreadyCoveredOverride)
            : $this->credits->alreadyCoveredLessons($studentId, (int) $courseClass->id);

        $billable = max(0, $gross - $creditPos - $alreadyCovered);
        $lessonsCredited = max(0, min($creditPos, max(0, $gross - $alreadyCovered)));
        $price = Money::round($unitPrice ?? (float) ($courseClass->course?->lesson_price ?? 0));
        $listLessons = max(0, $packageCap);

        return [
            'past_attended' => $pastAttended,
            'leave_before' => $leaveBefore,
            'unmarked_past' => $unmarkedPast,
            'future_sched' => $futureSched,
            'gross_lessons' => $gross,
            'credit_pos' => $creditPos,
            'already_covered' => $alreadyCovered,
            'billable_lessons' => $billable,
            'lessons_credited' => $lessonsCredited,
            'package_lessons' => $packageLessons,
            'package_cap' => $packageCap,
            'list_lessons' => $listLessons,
            'list_amount' => Money::multiply($listLessons, $price),
            'original_amount' => Money::multiply($billable, $price),
            'unit_price' => $price,
            'anchor_date' => $anchor,
            'enrolled_at' => $enrolledDate,
        ];
    }

    /**
     * 单人结算报价：不收整包，只按已上课次（该课程负余额绝对值）× 单价。
     *
     * @return array{billable_lessons: int, lessons_credited: int, original_amount: float}
     */
    public function settlementQuote(int $lessonCredit, float $unitPrice): array
    {
        $attended = max(0, -$lessonCredit);

        return [
            'billable_lessons' => $attended,
            'lessons_credited' => 0,
            'original_amount' => Money::multiply($attended, $unitPrice),
        ];
    }
}
