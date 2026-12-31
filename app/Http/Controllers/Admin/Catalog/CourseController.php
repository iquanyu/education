<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Query\CourseQuery;
use App\Domain\Catalog\Services\CourseService;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function __construct(
        protected CourseQuery $query,
        protected CourseService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Course::class);

        return Inertia::render('catalog/Index', [
            'courses' => $this->query->paginate($request),
            'filters' => $request->only(['search', 'status', 'course_type']),
        ]);
    }

    /**
     * 课程详情：目录属性 + 班级列表（教师/时段/课表）+ 结课报告（已结课时）。
     */
    public function show(Course $course): Response
    {
        $this->authorize('viewAny', Course::class);

        $course->load([
            'classes.teacher:id,name',
            'finishReport.finishedBy:id,name',
        ]);

        $classes = $course->classes
            ->map(fn ($class) => [
                'id' => $class->id,
                'name' => $class->name,
                'teacher_name' => $class->teacher?->name,
                'time_range' => substr((string) $class->start_time, 0, 5).' - '.substr((string) $class->end_time, 0, 5),
                'class_dates' => $class->class_dates ?? [],
                'status' => $class->status->value,
            ]);

        // 单课程经营汇总：在读人数 + 累计实收（非结转，含已退费单的原实收）
        $classIds = $course->classes->pluck('id');
        $activeStudents = Enrollment::query()
            ->whereIn('course_class_id', $classIds)
            ->where('status', EnrollmentStatus::Active)
            ->count();
        $totalRevenue = (float) Payment::query()
            ->where('course_id', $course->id)
            ->where('status', PaymentStatus::Paid)
            ->where('payment_method', '!=', PaymentMethod::Carry)
            ->sum('final_amount');

        $report = $course->finishReport;

        return Inertia::render('catalog/Show', [
            'course' => [
                ...$course->only(['id', 'name', 'description', 'lesson_price', 'total_lessons', 'total_price', 'status', 'is_enrollable', 'start_date', 'end_date']),
                'classes' => $classes,
                'finished_at' => $course->finished_at?->toDateTimeString(),
                'finished_by_name' => $course->finishReport?->finishedBy?->name,
                'active_students' => $activeStudents,
                'total_revenue' => round($totalRevenue, 2),
                // 结课总结（结课报告快照）：结算/欠款/结转/作废汇总
                'finishSummary' => $report !== null ? [
                    'settled_students' => $report->settled_students,
                    'collected_amount' => (float) $report->collected_amount,
                    'historical_debt_students' => $report->historical_debt_students,
                    'historical_debt_amount' => (float) $report->historical_debt_amount,
                    'balance_students' => $report->balance_students,
                    'balance_lessons' => $report->balance_lessons,
                    'balance_cash_amount' => (float) $report->balance_cash_amount,
                    'voided_schedules' => $report->voided_schedules,
                    'canceled_installments' => $report->canceled_installments,
                    'completed_makeups' => $report->completed_makeups,
                ] : null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Course::class);

        $validated = $request->validate(CourseService::rules(), [], CourseService::attributes());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '课程创建成功']);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $validated = $request->validate(CourseService::rules(), [], CourseService::attributes());

        $this->service->update($course, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '课程更新成功']);
    }

    public function destroy(Course $course): RedirectResponse
    {
        $this->authorize('delete', $course);

        $this->service->delete($course);

        return back()->with('toast', ['type' => 'success', 'message' => '课程删除成功']);
    }
}
