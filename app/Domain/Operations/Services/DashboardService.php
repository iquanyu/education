<?php

namespace App\Domain\Operations\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * 仪表盘（老仓 DashboardService 移植，按新仓模型裁剪：
 * enrollments 表替代 course_class_student、无 schedule_type、
 * 退费走 payment_refunds、班级结束日以 class_dates 末位为准）。
 *
 * teacher 视角：只看本班（teacher_id 关联）；财务卡片仅 admin/staff。
 */
class DashboardService
{
    public function __construct(protected TodoService $todos) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();

        $todayClasses = $this->todayClasses($user, $today);
        $income = $user->canManageOperations()
            ? $this->monthIncome($user, $monthStart, $monthEnd)
            : ['gross' => 0.0, 'refund' => 0.0, 'net' => 0.0];

        return [
            'stats' => $this->studentStats($user),
            'businessStats' => [
                'todayClasses' => count($todayClasses),
                'monthIncome' => $income['gross'],
                'monthRefund' => $income['refund'],
                'monthNetIncome' => $income['net'],
                'monthNewStudents' => $this->monthNewStudents($user, $monthStart, $monthEnd),
                'pendingPayments' => $this->enrollmentCount($user, [EnrollmentPaymentStatus::PendingPayment]),
                'overduePayments' => $this->enrollmentCount($user, [EnrollmentPaymentStatus::Overdue]),
                'trialEnrollments' => $this->enrollmentCount($user, [EnrollmentPaymentStatus::Trial]),
            ],
            'todayClasses' => $todayClasses,
            'upcomingClasses' => $this->upcomingClasses($user),
            'trends' => [
                'income' => $this->incomeTrend($user),
                'students' => $this->studentTrend($user),
            ],
            'attendanceStats' => $this->attendanceStats($user, $monthStart, $monthEnd),
            'todos' => $this->todos->build($user, 12),
            'canViewFinance' => $user->canManageOperations(),
        ];
    }

    /**
     * 待办中心全量载荷。
     *
     * @return array{todos: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function buildTodoCenter(User $user): array
    {
        return $this->todos->buildCenter($user);
    }

    /**
     * @return array{total: int, active: int}
     */
    protected function studentStats(User $user): array
    {
        // 新仓无 students.status：在读 = 存在 active 报名（四标签推导口径）；
        // 总数 = 范围内全部学员（老仓口径），teacher 视角为本班（含历史）学员
        $activeIds = $this->activeStudentIds($user);

        $totalQuery = Student::query();

        if (! $user->canManageOperations()) {
            $teacherId = $user->teacher?->id;
            $scopeIds = $teacherId === null
                ? []
                : Enrollment::query()
                    ->whereHas('courseClass', fn ($q) => $q->where('teacher_id', $teacherId))
                    ->distinct()
                    ->pluck('student_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            $totalQuery->whereIntegerInRaw('id', $scopeIds === [] ? [0] : $scopeIds);
        }

        return [
            'total' => (int) $totalQuery->count(),
            'active' => $activeIds === [] ? 0 : Student::query()->whereIntegerInRaw('id', $activeIds)->count(),
        ];
    }

    /**
     * 范围内「在读」学员（teacher 视角只算本班报名）。
     *
     * @return list<int>
     */
    protected function activeStudentIds(User $user): array
    {
        $query = Enrollment::query()
            ->where('status', EnrollmentStatus::Active)
            ->select('student_id');

        if (! $user->canManageOperations()) {
            // teacher 角色：按任教班级收窄；无教师档案 fail-closed 空集
            $teacherId = $user->teacher?->id;
            $query->when($teacherId === null, fn ($q) => $q->whereRaw('1 = 0'))
                ->whereHas('courseClass', fn ($q) => $q->where('teacher_id', $teacherId));
        }

        return array_values(
            $query->distinct()
                ->pluck('student_id')
                ->map(fn ($id) => (int) $id)
                ->all(),
        );
    }

    protected function monthNewStudents(User $user, Carbon $monthStart, Carbon $monthEnd): int
    {
        return Student::query()
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->whereIntegerInRaw('id', $this->activeStudentIds($user) ?: [0])
            ->count();
    }

    /**
     * @param  list<EnrollmentPaymentStatus>  $statuses
     */
    protected function enrollmentCount(User $user, array $statuses): int
    {
        $query = Enrollment::query()
            ->where('status', EnrollmentStatus::Active)
            ->whereIn('payment_status', array_map(fn ($s) => $s->value, $statuses));

        if (! $user->canManageOperations()) {
            $teacherId = $user->teacher?->id;
            $query->when($teacherId === null, fn ($q) => $q->whereRaw('1 = 0'))
                ->whereHas('courseClass', fn ($q) => $q->where('teacher_id', $teacherId));
        }

        return $query->count();
    }

    /**
     * @return array{gross: float, refund: float, net: float}
     */
    protected function monthIncome(User $user, Carbon $monthStart, Carbon $monthEnd): array
    {
        $gross = (float) Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('payment_date', [$monthStart, $monthEnd])
            ->sum('final_amount');

        // 退费金额走 payment_refunds（本月发生的退费，不论原缴费时间）
        $refund = (float) PaymentRefund::query()
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum('amount');

        return [
            'gross' => round($gross, 2),
            'refund' => round($refund, 2),
            'net' => round($gross - $refund, 2),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function todayClasses(User $user, string $today): array
    {
        $classes = $this->classesInRange($user, $today, $today);

        if ($classes === []) {
            return [];
        }

        // 每班一次 → 全部班级一次：两条分组聚合替代循环内逐班 COUNT（N+1 修复）
        $classIds = array_map(fn (CourseClass $class) => $class->id, $classes);
        $presenceByClass = AttendanceRecord::query()
            ->whereIntegerInRaw('course_class_id', $classIds)
            ->whereDate('class_date', $today)
            ->toBase()
            ->get()
            ->countBy(fn (object $record) => (int) $record->course_class_id);
        $studentCountByClass = Enrollment::query()
            ->whereIntegerInRaw('course_class_id', $classIds)
            ->where('status', EnrollmentStatus::Active)
            ->where(fn ($q) => $q
                ->whereNull('enrolled_at')
                ->orWhere('enrolled_at', '<=', $today.' 23:59:59'))
            ->toBase()
            ->get(['course_class_id'])
            ->countBy(fn (object $row) => (int) $row->course_class_id);

        $today = collect($classes)
            ->map(function (CourseClass $class) use ($today, $presenceByClass, $studentCountByClass) {
                $presence = $presenceByClass->get($class->id, 0);
                $studentCount = $studentCountByClass->get($class->id, 0);

                return [
                    'id' => $class->id,
                    'course_name' => $class->course->name,
                    'class_name' => $class->name,
                    'teacher_name' => $class->teacher?->name,
                    'classroom_name' => $class->classroom?->name,
                    'start_time' => substr((string) $class->start_time, 0, 5),
                    'end_time' => substr((string) $class->end_time, 0, 5),
                    'has_attendance' => $presence > 0,
                    'needs_attendance' => $presence < $studentCount,
                    'not_marked_count' => max(0, $studentCount - $presence),
                    'attendance_url' => "/admin/attendance/roll-call?class_id={$class->id}&date={$today}",
                ];
            })
            ->sortBy('start_time')
            ->values();

        return array_values($today->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function upcomingClasses(User $user): array
    {
        $from = Carbon::tomorrow()->toDateString();
        $to = Carbon::now()->addDays((int) config('edu.dashboard.upcoming_class_days'))->toDateString();

        $rows = collect($this->classesInRange($user, $from, $to))
            ->flatMap(fn (CourseClass $class) => collect($class->class_dates ?? [])
                ->filter(fn (string $date) => $date >= $from && $date <= $to)
                ->map(fn (string $date) => [
                    'id' => $class->id,
                    'date' => $date,
                    'course_name' => $class->course->name,
                    'class_name' => $class->name,
                    'teacher_name' => $class->teacher?->name,
                    'classroom_name' => $class->classroom?->name,
                    'start_time' => substr((string) $class->start_time, 0, 5),
                    'end_time' => substr((string) $class->end_time, 0, 5),
                ]))
            ->sortBy('date')
            ->values()
            ->take(10);

        return array_values($rows->all());
    }

    /**
     * @return array{labels: list<string>, data: list<float>}
     */
    protected function incomeTrend(User $user): array
    {
        $labels = [];
        $data = [];

        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $labels[] = $date->format('m月');
            $data[] = $user->canManageOperations()
                ? $this->monthIncome($user, $date->copy()->startOfMonth(), $date->copy()->endOfMonth())['net']
                : 0.0;
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * @return array{labels: list<string>, data: list<int>}
     */
    protected function studentTrend(User $user): array
    {
        $labels = [];
        $data = [];

        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $labels[] = $date->format('m月');
            $data[] = $this->monthNewStudents($user, $date->copy()->startOfMonth(), $date->copy()->endOfMonth());
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * @return array<string, int|float>
     */
    protected function attendanceStats(User $user, Carbon $monthStart, Carbon $monthEnd): array
    {
        $query = AttendanceRecord::query()
            ->whereBetween('class_date', [$monthStart, $monthEnd]);

        if (! $user->canManageOperations()) {
            $teacherId = $user->teacher?->id;
            $query->when($teacherId === null, fn ($q) => $q->whereRaw('1 = 0'))
                ->whereHas('courseClass', fn ($q) => $q->where('teacher_id', $teacherId));
        }

        $records = $query->get(['status']);
        $total = $records->count();

        if ($total === 0) {
            return ['total' => 0, 'present' => 0, 'leave' => 0, 'presentRate' => 0.0];
        }

        $present = $records->where('status', AttendanceStatus::Present)->count();
        $leave = $records->where('status', AttendanceStatus::Leave)->count();

        return [
            'total' => $total,
            'present' => $present,
            'leave' => $leave,
            'presentRate' => round(($present / $total) * 100, 1),
        ];
    }

    /**
     * 班级 × 日期范围内有课的班级（含边界日）。
     *
     * @return list<CourseClass>
     */
    protected function classesInRange(User $user, string $from, string $to): array
    {
        /** @var list<CourseClass> $classes */
        $classes = $this->scopedClasses($user)
            ->get()
            ->filter(fn ($class) => collect($class->class_dates ?? [])
                ->contains(fn (string $date) => $date >= $from && $date <= $to))
            ->values()
            ->all();

        return $classes;
    }

    /**
     * @return Builder<CourseClass>
     */
    protected function scopedClasses(User $user): Builder
    {
        $query = CourseClass::query()
            ->with(['course:id,name', 'teacher:id,name', 'classroom:id,name'])
            ->where('status', 'active');

        if (! $user->canManageOperations()) {
            $teacherId = $user->teacher?->id;
            $query->when($teacherId === null, fn ($q) => $q->whereRaw('1 = 0'))
                ->where('teacher_id', $teacherId);
        }

        return $query;
    }
}
