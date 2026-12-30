<?php

namespace App\Domain\Operations\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Billing\Query\OverdueQuery;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 学员健康度（老仓 StudentHealthService 移植）。
 *
 * 四类预警：欠费（OverdueQuery 三口径）/ 低课时余额 / 低出勤率 / 高请假率；
 * 金额始终为本期锚点应收，不随出勤窗口变化。
 */
class StudentHealthService
{
    public const SCOPE_DAYS30 = 'days30';

    public const SCOPE_TERM = 'term';

    public function __construct(protected OverdueQuery $overdueQuery) {}

    /**
     * @return array<string, mixed>
     */
    public function build(string $scope = self::SCOPE_DAYS30): array
    {
        if (! in_array($scope, [self::SCOPE_DAYS30, self::SCOPE_TERM], true)) {
            $scope = self::SCOPE_DAYS30;
        }

        $lowCreditThreshold = (int) config('edu.health_low_credit', 3);
        $attendanceDays = max(1, (int) config('edu.health_attendance_days', 30));
        $minSessions = (int) config('edu.health_min_sessions', 4);
        $lowAttendanceRate = (float) config('edu.health_low_attendance_rate', 0.7);
        $highLeaveRate = (float) config('edu.health_high_leave_rate', 0.3);

        $overdue = collect($this->overdueQuery->overdueStudents());
        $overdueByStudent = $overdue->groupBy('student_id');

        $lowCreditIds = DB::table('student_course_credits')
            ->where('lesson_credit', '<=', $lowCreditThreshold)
            ->where('lesson_credit', '>=', 0)
            ->pluck('student_id')
            ->unique()
            ->all();

        $attendanceStats = $scope === self::SCOPE_TERM
            ? $this->termAttendanceStats()
            : $this->daysAttendanceStats($attendanceDays);

        $attendanceFlagIds = [];
        foreach ($attendanceStats as $studentId => $att) {
            $total = (int) $att->total;
            if ($total < $minSessions) {
                continue;
            }

            $rate = (int) $att->present_count / $total;

            if ($rate < $lowAttendanceRate || ((int) $att->leave_count / $total) >= $highLeaveRate) {
                $attendanceFlagIds[] = (int) $studentId;
            }
        }

        $candidateIds = collect($overdueByStudent->keys())
            ->merge($lowCreditIds)
            ->merge($attendanceFlagIds)
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            return $this->emptyResult($scope, $attendanceDays, $lowCreditThreshold, $minSessions, $lowAttendanceRate, $highLeaveRate);
        }

        // 排除已结课学员（无 active 报名者不算在读健康度对象；有欠费仍保留）
        $students = Student::query()
            ->whereIn('id', $candidateIds)
            ->orderBy('name')
            ->get(['id', 'name', 'parent_name', 'parent_phone']);

        $minCreditsByStudent = DB::table('student_course_credits')
            ->whereIn('student_id', $students->pluck('id'))
            ->groupBy('student_id')
            ->selectRaw('student_id, MIN(lesson_credit) as min_credit')
            ->pluck('min_credit', 'student_id');

        $rows = [];
        $summary = [
            'overdue' => 0,
            'low_credit' => 0,
            'low_attendance' => 0,
            'high_leave' => 0,
            'total' => 0,
        ];

        foreach ($students as $student) {
            $flags = [];
            $overdueRows = $overdueByStudent->get($student->id, collect());
            $isOverdue = $overdueRows->isNotEmpty();
            if ($isOverdue) {
                $flags[] = 'overdue';
                $summary['overdue']++;
            }

            $minCreditRaw = $minCreditsByStudent->get($student->id);
            $minCredit = $minCreditRaw === null ? null : (int) $minCreditRaw;
            if (! $isOverdue && $minCredit !== null && $minCredit <= $lowCreditThreshold) {
                $flags[] = 'low_credit';
                $summary['low_credit']++;
            }

            $att = $attendanceStats->get($student->id);
            $total = (int) ($att->total ?? 0);
            $leave = (int) ($att->leave_count ?? 0);
            $present = (int) ($att->present_count ?? 0);
            $rate = $total > 0 ? round($present / $total, 2) : null;

            if ($total >= $minSessions && $rate !== null && $rate < $lowAttendanceRate) {
                $flags[] = 'low_attendance';
                $summary['low_attendance']++;
            }

            if ($total >= $minSessions && $leave / $total >= $highLeaveRate) {
                $flags[] = 'high_leave';
                $summary['high_leave']++;
            }

            if ($flags === []) {
                continue;
            }

            $summary['total']++;
            // 金额始终为本期锚点应收，不随出勤窗口变化
            $overdueAmount = round((float) $overdueRows->sum('unpaid_amount'), 2);
            $rows[] = [
                'student_id' => $student->id,
                'student_name' => $student->name,
                'parent_phone' => $student->parent_phone,
                'flags' => $flags,
                'flag_count' => count($flags),
                'min_lesson_credit' => $minCredit,
                'attendance_rate' => $rate,
                'leave_count' => $leave,
                'session_count' => $total,
                'present_count' => $present,
                'overdue_amount' => $overdueAmount,
            ];
        }

        usort($rows, function (array $a, array $b): int {
            $byFlags = $b['flag_count'] <=> $a['flag_count'];
            if ($byFlags !== 0) {
                return $byFlags;
            }

            return $b['overdue_amount'] <=> $a['overdue_amount'];
        });

        return [
            'students' => $rows,
            'summary' => $summary,
            'scope' => $scope,
            'thresholds' => [
                'scope' => $scope,
                'attendance_days' => $attendanceDays,
                'low_credit' => $lowCreditThreshold,
                'min_sessions' => $minSessions,
                'low_attendance_rate' => $lowAttendanceRate,
                'high_leave_rate' => $highLeaveRate,
            ],
        ];
    }

    /**
     * @return Collection<int|string, object{student_id: int, total: int, leave_count: int, present_count: int}>
     */
    protected function daysAttendanceStats(int $attendanceDays): Collection
    {
        $since = now()->subDays($attendanceDays)->toDateString();

        /** @var Collection<int|string, object{student_id: int, total: int, leave_count: int, present_count: int}> */
        return DB::table('attendance_records')
            ->whereDate('class_date', '>=', $since)
            ->selectRaw(
                'student_id, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as leave_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as present_count',
                [AttendanceStatus::Leave->value, AttendanceStatus::Present->value],
            )
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');
    }

    /**
     * 本期：active 报名班级、报名日及之后的已点名课次。
     *
     * @return Collection<int|string, object{student_id: int, total: int, leave_count: int, present_count: int}>
     */
    protected function termAttendanceStats(): Collection
    {
        /** @var Collection<int|string, object{student_id: int, total: int, leave_count: int, present_count: int}> */
        return DB::table('attendance_records as ar')
            ->join('enrollments as e', function ($join): void {
                $join->on('e.student_id', '=', 'ar.student_id')
                    ->on('e.course_class_id', '=', 'ar.course_class_id')
                    ->where('e.status', '=', EnrollmentStatus::Active->value);
            })
            ->whereRaw('ar.class_date >= DATE(e.enrolled_at)')
            ->selectRaw(
                'ar.student_id, COUNT(*) as total, SUM(CASE WHEN ar.status = ? THEN 1 ELSE 0 END) as leave_count, SUM(CASE WHEN ar.status = ? THEN 1 ELSE 0 END) as present_count',
                [AttendanceStatus::Leave->value, AttendanceStatus::Present->value],
            )
            ->groupBy('ar.student_id')
            ->get()
            ->keyBy('student_id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyResult(string $scope, int $attendanceDays, int $lowCreditThreshold, int $minSessions, float $lowAttendanceRate, float $highLeaveRate): array
    {
        return [
            'students' => [],
            'summary' => ['overdue' => 0, 'low_credit' => 0, 'low_attendance' => 0, 'high_leave' => 0, 'total' => 0],
            'scope' => $scope,
            'thresholds' => [
                'scope' => $scope,
                'attendance_days' => $attendanceDays,
                'low_credit' => $lowCreditThreshold,
                'min_sessions' => $minSessions,
                'low_attendance_rate' => $lowAttendanceRate,
                'high_leave_rate' => $highLeaveRate,
            ],
        ];
    }
}
