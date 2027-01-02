<?php

namespace App\Http\Controllers\Admin\Student;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Models\StudentCustomTag;
use App\Domain\Student\Query\StudentDetailDto;
use App\Domain\Student\Query\StudentListDto;
use App\Domain\Student\Query\StudentQuery;
use App\Domain\Student\Query\StudentTagResolver;
use App\Domain\Student\Services\StudentCustomTagService;
use App\Domain\Student\Services\StudentService;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        protected StudentQuery $query,
        protected StudentService $service,
        protected DtoRedactor $redactor,
        protected StudentTagResolver $tags,
        protected StudentCustomTagService $customTags,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        /** @var LengthAwarePaginator<int, StudentListDto> $paginator */
        $paginator = $this->query->paginate($request);

        // PII 中央脱敏（teacher 一律打码）
        /** @var Collection<int, StudentListDto> $dtos */
        $dtos = $this->redactor->redactAll(
            Collection::make($paginator->items()),
            $request->user(),
        );
        $paginator->setCollection($dtos);

        // 自定义标签（表单可选 + 列表行展示，批量取名避免 N+1）
        /** @var list<int> $studentIds */
        $studentIds = collect($paginator->items())->map(fn ($dto): int => (int) $dto->id)->values()->all();
        $tagMap = $this->customTags->namesForStudents($studentIds);

        return Inertia::render('student/Index', [
            'students' => $paginator->through(
                fn (StudentListDto $dto): StudentListDto => $dto->withCustomTags($tagMap[(int) $dto->id] ?? []),
            ),
            'allTags' => StudentCustomTag::query()->orderBy('id')->get(['id', 'name'])
                ->map(fn (StudentCustomTag $tag): array => ['value' => (int) $tag->id, 'label' => $tag->name])
                ->values()->all(),
            'filters' => $request->only(['search', 'school_id', 'grade', 'community_id', 'source', 'tag']),
            'schools' => School::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (School $school): array => ['value' => $school->id, 'label' => $school->name])
                ->values()->all(),
            'communities' => Community::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Community $community): array => ['value' => $community->id, 'label' => $community->name])
                ->values()->all(),
            'canFinishStudents' => $request->user()->canManageOperations(),
        ]);
    }

    public function show(Request $request, Student $student): Response
    {
        $this->authorize('view', $student);

        $student->load(['school:id,name', 'community:id,name']);

        /** @var list<object{id: int, course_class_id: int, course_id: int, class_name: string, course_name: string, payment_status: string, status: string, enrolled_at: string|null, dropped_at: string|null}> $enrollmentRows */
        $enrollmentRows = Enrollment::query()
            ->join('course_classes', 'enrollments.course_class_id', '=', 'course_classes.id')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->where('enrollments.student_id', $student->id)
            ->orderByDesc('enrollments.enrolled_at')
            ->orderByDesc('enrollments.id')
            ->toBase()
            ->get(['enrollments.id', 'enrollments.course_class_id', 'enrollments.course_id', 'enrollments.payment_status', 'enrollments.status', 'enrollments.enrolled_at', 'enrollments.dropped_at', 'course_classes.name as class_name', 'courses.name as course_name'])
            ->all();

        // 学员报过的课程（补录课次弹窗选择用；含已结课课程——结课抵欠场景）
        /** @var list<array{id: int, name: string, is_finished: bool}> $enrolledCourses */
        $enrolledCourses = collect($enrollmentRows)
            ->map(fn (object $row): array => ['id' => (int) $row->course_id, 'name' => $row->course_name])
            ->unique('id')
            ->values()
            ->all();

        // 各课程剩余课次 + 近期课次流水（has_active 区分在读课次 vs 结课后余额：
        // 无在读报名的正余额是结课待处置资产，不能混进「剩余课次」）
        $credits = StudentCourseCredit::query()
            ->join('courses', 'courses.id', '=', 'student_course_credits.course_id')
            ->where('student_course_credits.student_id', $student->id)
            ->where('student_course_credits.lesson_credit', '!=', 0)
            ->orderByDesc('student_course_credits.lesson_credit')
            ->orderBy('student_course_credits.course_id')
            ->toBase()
            ->get(['student_course_credits.course_id', 'student_course_credits.lesson_credit', 'courses.name as course_name'])
            ->all();

        $activeCourseIds = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->pluck('course_id')
            ->all();

        $ledgers = StudentCreditLedger::query()
            ->join('courses', 'courses.id', '=', 'student_credit_ledgers.course_id')
            ->leftJoin('course_classes', 'course_classes.id', '=', 'student_credit_ledgers.course_class_id')
            ->where('student_credit_ledgers.student_id', $student->id)
            ->orderByDesc('student_credit_ledgers.created_at')
            ->limit(20)
            ->toBase()
            ->get(['student_credit_ledgers.id', 'student_credit_ledgers.type', 'student_credit_ledgers.lessons_delta', 'student_credit_ledgers.remark', 'student_credit_ledgers.created_at', 'courses.name as course_name', 'course_classes.name as class_name'])
            ->all();

        // PII 中央脱敏：家长手机号/住址/备注 teacher 一律打码（#[Sensitive] 声明）
        $detail = $this->redactor->redact(
            StudentDetailDto::from($student, $this->tags->resolve($student)),
            $request->user(),
        );

        // 历史班级考勤统计：学员×班级 出勤/请假/补课次数
        $attendanceStats = DB::table('attendance_records')
            ->where('student_id', $student->id)
            ->whereIn('course_class_id', collect($enrollmentRows)->pluck('course_class_id')->unique()->all())
            ->selectRaw('course_class_id, sum(status = "present") as present, sum(status = "leave") as leave_count, sum(status = "makeup") as makeup')
            ->groupBy('course_class_id')
            ->get()
            ->keyBy('course_class_id');

        return Inertia::render('student/Show', [
            'student' => $detail,
            'enrollments' => array_map(function (object $row) use ($attendanceStats): array {
                $stat = $attendanceStats->get($row->course_class_id);

                return [
                    'id' => (int) $row->id,
                    'course_class_id' => (int) $row->course_class_id,
                    'course_id' => (int) $row->course_id,
                    'class_name' => $row->class_name,
                    'course_name' => $row->course_name,
                    'payment_status' => PaymentStatus::from($row->payment_status)->label(),
                    'status' => EnrollmentStatus::from($row->status)->label(),
                    'status_value' => $row->status,
                    'enrolled_at' => $row->enrolled_at,
                    'dropped_at' => $row->dropped_at,
                    'attendance' => $stat !== null
                        ? ['present' => (int) $stat->present, 'leave' => (int) $stat->leave_count, 'makeup' => (int) $stat->makeup]
                        : ['present' => 0, 'leave' => 0, 'makeup' => 0],
                ];
            }, $enrollmentRows),
            'credits' => array_map(fn (object $row): array => [
                'course_id' => (int) $row->course_id,
                'course_name' => $row->course_name,
                'lesson_credit' => (int) $row->lesson_credit,
                'has_active' => in_array((int) $row->course_id, $activeCourseIds, true),
            ], $credits),
            'creditLedgers' => array_map(fn (object $row): array => [
                'id' => (int) $row->id,
                'type' => $row->type,
                'lessons_delta' => (int) $row->lessons_delta,
                'remark' => $row->remark,
                'created_at' => (string) $row->created_at,
                'course_name' => $row->course_name,
                'class_name' => $row->class_name,
            ], $ledgers),
            'examResults' => $this->examResultRows($student),
            'customTags' => $student->customTags()->orderBy('id')->get()->map(fn ($tag): array => [
                'id' => (int) $tag->id,
                'name' => $tag->name,
            ])->values()->all(),
            // 转介绍关系：由谁介绍（referral 链上游）+ 介绍了谁（下游）
            'referrals' => [
                'referred_by' => $student->referred_by_student_id !== null
                    ? Student::query()->whereKey($student->referred_by_student_id)->first(['id', 'name'])?->only(['id', 'name'])
                    : null,
                'referred' => Student::query()
                    ->where('referred_by_student_id', $student->id)
                    ->orderBy('id')
                    ->get(['id', 'name'])
                    ->map(fn (Student $row): array => ['id' => $row->id, 'name' => $row->name])
                    ->values()
                    ->all(),
            ],
            // 补录课次弹窗的课程选择（学员报过的课，含已结课——结课抵欠）
            'enrolledCourses' => $enrolledCourses,
        ]);
    }

    /**
     * 成绩趋势 JSON 端点（学员页成绩 tab 懒加载）。
     */
    public function examResults(Student $student): JsonResponse
    {
        $this->authorize('view', $student);

        return response()->json($this->examResultRows($student));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function examResultRows(Student $student): array
    {
        /** @var list<object{exam_id: int, exam_name: string, exam_date: string, exam_exam_type: string, score: string, total_score: string, percentage: float, grade_label: string, trend: string, remark: string|null}> $rows */
        $rows = ExamResult::query()
            ->join('exams', 'exams.id', '=', 'exam_results.exam_id')
            ->where('exam_results.student_id', $student->id)
            ->orderBy('exams.exam_date')
            ->toBase()
            ->get(['exam_results.exam_id', 'exam_results.score', 'exam_results.total_score', 'exam_results.trend', 'exam_results.remark', 'exams.name as exam_name', 'exams.exam_date', 'exams.exam_type as exam_exam_type'])
            ->all();

        $mapped = [];
        foreach ($rows as $row) {
            // join 行不走模型 cast：日期/枚举显式解析
            $examDate = Carbon::parse($row->exam_date);
            $halfYear = (int) $examDate->format('n') <= 6 ? '上半年' : '下半年';

            $mapped[] = [
                'exam_id' => (int) $row->exam_id,
                'exam_name' => $row->exam_name,
                'exam_display_name' => $row->exam_name.'（'.$halfYear.'）',
                'exam_date' => $examDate->format('Y-m-d'),
                'exam_type' => ExamType::from($row->exam_exam_type)->label(),
                'score' => $row->score,
                'total_score' => $row->total_score,
                'percentage' => round(((float) $row->score / (float) $row->total_score) * 100, 2),
                'grade_label' => $this->gradeLabel((float) $row->score, (float) $row->total_score),
                'trend' => $row->trend,
                'remark' => $row->remark,
            ];
        }

        return $mapped;
    }

    protected function gradeLabel(float $score, float $total): string
    {
        $percentage = $total > 0 ? ($score / $total) * 100 : 0.0;

        return match (true) {
            $percentage >= 90 => '优秀',
            $percentage >= 80 => '良好',
            $percentage >= 70 => '中等',
            $percentage >= 60 => '及格',
            default => '不及格',
        };
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Student::class);

        $validated = $request->validate(StudentService::rules());

        $this->service->create($validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学员创建成功']);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('update', $student);

        $validated = $request->validate(StudentService::rules());

        $this->service->update($student, $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '学员更新成功']);
    }

    public function destroy(Student $student): RedirectResponse
    {
        $this->authorize('delete', $student);

        $this->service->delete($student);

        return back()->with('toast', ['type' => 'success', 'message' => '学员删除成功']);
    }
}
