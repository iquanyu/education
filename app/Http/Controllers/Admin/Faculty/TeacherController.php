<?php

namespace App\Http\Controllers\Admin\Faculty;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Faculty\Data\TeacherStatus;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Faculty\Query\TeacherListDto;
use App\Domain\Faculty\Query\TeacherQuery;
use App\Domain\Faculty\Services\TeacherService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function __construct(
        protected TeacherQuery $query,
        protected TeacherService $service,
        protected DtoRedactor $redactor,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Teacher::class);

        /** @var LengthAwarePaginator<int, TeacherListDto> $paginator */
        $paginator = $this->query->paginate($request);

        /** @var Collection<int, TeacherListDto> $dtos */
        $dtos = $this->redactor->redactAll(
            Collection::make($paginator->items()),
            $request->user(),
        );
        $paginator->setCollection($dtos);

        return Inertia::render('faculty/Index', [
            'teachers' => $paginator,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function show(Request $request, Teacher $teacher): Response
    {
        $this->authorize('view', $teacher);

        $classes = CourseClass::query()
            ->where('teacher_id', $teacher->id)
            ->with('course:id,name')
            ->withCount(['enrollments as active_enrollment_count' => fn ($q) => $q
                ->where('status', EnrollmentStatus::Active)])
            ->orderByDesc('id')
            ->get();

        $teacherDto = $this->redactor->redact(
            TeacherListDto::from($teacher),
            $request->user(),
        );

        return Inertia::render('faculty/Show', [
            'teacher' => $teacherDto,
            'statusLabel' => match ($teacher->status) {
                TeacherStatus::Active => '在职',
                TeacherStatus::Inactive => '停用',
            },
            'classes' => $classes->map(function (CourseClass $class): array {
                $dates = $class->class_dates;
                /** @var int $activeCount */
                $activeCount = $class->active_enrollment_count;

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'course_name' => $class->course->name,
                    'time_range' => $class->start_time.'-'.$class->end_time,
                    'date_range' => $dates !== []
                        ? substr($dates[0] ?? '', 0, 10).' ~ '.substr((string) end($dates), 0, 10)
                        : '—',
                    'lesson_count' => count($dates),
                    'status' => $class->status->value,
                    'status_label' => $class->status->label(),
                    'enrollment_count' => $activeCount,
                ];
            })->all(),
            'stats' => [
                'active_classes' => $classes->where('status', ClassStatus::Active)->count(),
                'total_classes' => $classes->count(),
                'total_lessons' => $classes->sum(fn (CourseClass $class): int => count($class->class_dates ?? [])),
                // 本月已排课次（发课时费的区间口径）：排课日 ∈ 本月，停课班剔除
                'month_lessons' => $classes
                    ->where('status', ClassStatus::Active)
                    ->sum(fn (CourseClass $class): int => count(array_filter(
                        $class->class_dates ?? [],
                        fn (string $date): bool => Carbon::parse($date)->isCurrentMonth(),
                    ))),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Teacher::class);

        $validated = $request->validate(TeacherService::rules());
        $validated = TeacherService::normalizeLoginFields($validated);

        $this->service->create($validated);

        $message = ! empty($validated['create_login'])
            ? '教师创建成功，已开通登录账号'
            : '教师创建成功';

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    public function update(Request $request, Teacher $teacher): RedirectResponse
    {
        $this->authorize('update', $teacher);

        $validated = $request->validate(TeacherService::rules());
        $validated = TeacherService::normalizeLoginFields($validated, $teacher);

        $this->service->update($teacher, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '教师更新成功']);
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        $this->authorize('delete', $teacher);

        $this->service->delete($teacher);

        return back()->with('toast', ['type' => 'success', 'message' => '教师删除成功']);
    }
}
