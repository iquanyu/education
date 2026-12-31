<?php

namespace App\Domain\Operations\Services;

use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Examination\Models\Exam;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * 待办中心（老仓 DashboardService::todos 拆出，按新仓模型裁剪）。
 *
 * 六类来源：漏点名（今日+近 7 天） / 试听待确认 / 待缴费·欠费
 * （admin/staff） / 补课待完成 / 成绩未录入（近 N 天 0 成绩） / 即将结课。
 */
class TodoService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function build(User $user, int $limit = 12): array
    {
        return array_slice($this->collect($user), 0, $limit);
    }

    /**
     * @return array{todos: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function buildCenter(User $user): array
    {
        $todos = $this->collect($user, 80);
        $summary = [
            'total' => count($todos),
            'attendance' => 0,
            'trial' => 0,
            'payment' => 0,
            'makeup' => 0,
            'exam' => 0,
            'expiring' => 0,
        ];

        foreach ($todos as $todo) {
            $type = (string) ($todo['type'] ?? '');
            if (array_key_exists($type, $summary) && $type !== 'total') {
                $summary[$type]++;
            }
        }

        return ['todos' => $todos, 'summary' => $summary];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function collect(User $user, int $limit = 80): array
    {
        $today = Carbon::today()->toDateString();
        $todos = [];

        foreach ($this->attendanceTodos($user, $today) as $todo) {
            $todos[] = $todo;
        }

        $trialQuery = Enrollment::query()
            ->join('course_classes', 'enrollments.course_class_id', '=', 'course_classes.id')
            ->join('students', 'enrollments.student_id', '=', 'students.id')
            ->where('enrollments.status', EnrollmentStatus::Active)
            ->where('enrollments.payment_status', EnrollmentPaymentStatus::Trial)
            ->orderByDesc('enrollments.enrolled_at')
            ->limit(10);

        if ($user->teacher !== null) {
            $trialQuery->where('course_classes.teacher_id', $user->teacher->id);
        }

        /** @var list<\stdClass> $trialRows */
        $trialRows = $trialQuery->toBase()->get(['enrollments.student_id', 'students.name as student_name', 'enrollments.course_class_id', 'course_classes.name as class_name']);

        foreach ($trialRows as $row) {
            $todos[] = [
                'id' => "trial-{$row->student_id}-{$row->course_class_id}",
                'type' => 'trial',
                'title' => $row->student_name.' - 试听待确认',
                'description' => $row->class_name,
                'href' => "/admin/classes/{$row->course_class_id}",
            ];
        }

        if ($user->canManageOperations()) {
            $paymentQuery = Enrollment::query()
                ->join('course_classes', 'enrollments.course_class_id', '=', 'course_classes.id')
                ->join('students', 'enrollments.student_id', '=', 'students.id')
                ->where('enrollments.status', EnrollmentStatus::Active)
                ->whereIn('enrollments.payment_status', [
                    EnrollmentPaymentStatus::PendingPayment->value,
                    EnrollmentPaymentStatus::Overdue->value,
                ])
                ->orderByDesc('enrollments.updated_at')
                ->limit(10);

            /** @var list<\stdClass> $paymentRows */
            $paymentRows = $paymentQuery->toBase()->get(['enrollments.student_id', 'students.name as student_name', 'enrollments.course_class_id', 'course_classes.name as class_name', 'enrollments.payment_status', 'enrollments.due_date', 'enrollments.enrolled_at']);

            foreach ($paymentRows as $row) {
                $label = $row->payment_status === EnrollmentPaymentStatus::Overdue->value ? '欠费待催' : '待缴费';
                // 逾期天数：截止日（空回退报名日）距今——催缴优先级依据
                $anchor = $row->due_date ?? substr((string) $row->enrolled_at, 0, 10);
                $days = ($anchor !== '' && $anchor < today()->toDateString())
                    ? (int) today()->diffInDays(Carbon::parse($anchor), false)
                    : 0;
                $todos[] = [
                    'id' => "pay-{$row->student_id}-{$row->course_class_id}",
                    'type' => 'payment',
                    'title' => $row->student_name.' - '.$label,
                    'description' => $days > 0
                        ? $row->class_name.' · 逾期 '.$days.' 天'
                        : $row->class_name,
                    'href' => "/admin/students/{$row->student_id}",
                ];
            }
        }

        $makeupQuery = MakeupClass::query()
            ->with(['student:id,name', 'originalClass:id,name'])
            ->where('status', MakeupStatus::Pending)
            ->orderBy('makeup_date')
            ->limit(10);

        if ($user->teacher !== null) {
            $makeupQuery->where(function ($q) use ($user) {
                $q->whereHas('originalClass', fn ($c) => $c->where('teacher_id', $user->teacher->id))
                    ->orWhereHas('makeupClass', fn ($c) => $c->where('teacher_id', $user->teacher->id));
            });
        }

        foreach ($makeupQuery->get() as $makeup) {
            $makeupDate = $makeup->makeup_date->format('Y-m-d');
            $todos[] = [
                'id' => 'makeup-'.$makeup->id,
                'type' => 'makeup',
                'title' => ($makeup->student->name ?? '学员').' - 补课待完成',
                'description' => ($makeup->originalClass->name ?? '原班')
                    .' · 计划 '.$makeupDate,
                'href' => '/admin/attendance/roll-call?class_id='.($makeup->makeup_class_id ?? $makeup->original_class_id)
                    .'&date='.$makeupDate,
            ];
        }

        foreach ($this->examTodos() as $todo) {
            $todos[] = $todo;
        }

        foreach ($this->expiringTodos($user) as $todo) {
            $todos[] = $todo;
        }

        return array_slice($todos, 0, $limit);
    }

    /**
     * 成绩未录入待办：近 N 天（edu.exam_todo_days，默认 45）内考试 0 成绩。
     *
     * @return list<array<string, mixed>>
     */
    protected function examTodos(): array
    {
        $days = max(1, (int) config('edu.exam_todo_days', 45));
        $today = Carbon::today()->toDateString();
        $from = Carbon::today()->subDays($days)->toDateString();

        $todos = [];

        $examRows = Exam::query()
            ->withCount('examResults')
            ->whereDate('exam_date', '>=', $from)
            ->whereDate('exam_date', '<=', $today)
            ->orderByDesc('exam_date')
            ->limit(10)
            ->get(['id', 'name', 'exam_date']);

        foreach ($examRows as $exam) {
            if ((int) $exam->exam_results_count > 0) {
                continue;
            }

            $todos[] = [
                'id' => 'exam-'.$exam->id,
                'type' => 'exam',
                'title' => $exam->name.' - 成绩未录入',
                'description' => '考试日 '.$exam->exam_date->format('Y-m-d'),
                'href' => "/admin/exams/{$exam->id}",
            ];
        }

        return $todos;
    }

    /**
     * 漏点名待办：今日未点完 + 近 7 天历史日期未点（有学员未标记）。
     *
     * @return list<array<string, mixed>>
     */
    protected function attendanceTodos(User $user, string $today): array
    {
        $todos = [];
        $from = Carbon::parse($today)->subDays(6)->toDateString();
        $until = Carbon::parse($today)->subDay()->toDateString();

        $query = CourseClass::query()
            ->with('course:id,name')
            ->where('status', 'active');

        if ($user->teacher !== null) {
            $query->where('teacher_id', $user->teacher->id);
        }

        foreach ($query->get(['id', 'name', 'course_id', 'class_dates', 'start_time']) as $class) {
            foreach ($class->class_dates ?? [] as $date) {
                if ($date < $from || $date > $today) {
                    continue;
                }

                $marked = AttendanceRecord::query()
                    ->where('course_class_id', $class->id)
                    ->whereDate('class_date', $date)
                    ->count();
                $studentCount = Enrollment::query()
                    ->where('course_class_id', $class->id)
                    ->where('status', EnrollmentStatus::Active)
                    ->where(fn ($q) => $q->whereNull('enrolled_at')->orWhere('enrolled_at', '<=', $date.' 23:59:59'))
                    ->count();

                if ($studentCount === 0 || $marked >= $studentCount) {
                    continue;
                }

                $todos[] = [
                    'id' => "att-{$class->id}-{$date}",
                    'type' => 'attendance',
                    'title' => $class->name.($date === $today ? ' - 今日未点完' : " - {$date} 未点完"),
                    'description' => ($class->course->name ?? '').' · 已点 '.$marked.'/'.$studentCount,
                    'href' => "/admin/attendance/roll-call?class_id={$class->id}&date={$date}",
                ];
            }
        }

        return $todos;
    }

    /**
     * 即将结课待办：class_dates 末位落在窗口内且仍有在读学员。
     *
     * @return list<array<string, mixed>>
     */
    protected function expiringTodos(User $user): array
    {
        $days = (int) config('edu.dashboard.expiring_class_days');
        $horizon = Carbon::today()->addDays($days)->toDateString();
        $today = Carbon::today()->toDateString();

        $query = CourseClass::query()
            ->with(['enrollments' => fn ($q) => $q->where('status', EnrollmentStatus::Active)->with('student:id,name')])
            ->where('status', 'active');

        if ($user->teacher !== null) {
            $query->where('teacher_id', $user->teacher->id);
        }

        $todos = [];

        foreach ($query->get(['id', 'name', 'class_dates']) as $class) {
            $dates = $class->class_dates ?? [];
            $endDate = $dates === [] ? null : max($dates);

            if ($endDate === null || $endDate < $today || $endDate > $horizon) {
                continue;
            }

            foreach ($class->enrollments as $enrollment) {
                $todos[] = [
                    'id' => "exp-{$class->id}-{$enrollment->student_id}",
                    'type' => 'expiring',
                    'title' => $enrollment->student->name.' - 即将结课',
                    'description' => $class->name.' 将于 '.$endDate.' 结束',
                    'href' => "/admin/classes/{$class->id}",
                    'end_date' => $endDate,
                ];
            }
        }

        return array_slice($todos, 0, 10);
    }
}
