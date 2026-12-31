<?php

namespace App\Http\Controllers\Admin\Student;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Billing\Models\StudentCourseCredit;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentListDto;
use App\Domain\Student\Query\StudentQuery;
use App\Domain\Student\Query\StudentTagResolver;
use App\Domain\Student\Services\StudentService;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        protected StudentQuery $query,
        protected StudentService $service,
        protected DtoRedactor $redactor,
        protected StudentTagResolver $tags,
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

        return Inertia::render('student/Index', [
            'students' => $paginator,
            'filters' => $request->only(['search', 'school_id', 'grade', 'community_id']),
            'canFinishStudents' => $request->user()->canManageOperations(),
        ]);
    }

    public function show(Student $student): Response
    {
        $this->authorize('view', $student);

        $student->load(['school:id,name', 'community:id,name']);

        /** @var list<object{id: int, course_class_id: int, class_name: string, course_name: string, payment_status: string, status: string, enrolled_at: string|null, dropped_at: string|null}> $enrollmentRows */
        $enrollmentRows = Enrollment::query()
            ->join('course_classes', 'enrollments.course_class_id', '=', 'course_classes.id')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->where('enrollments.student_id', $student->id)
            ->orderByDesc('enrollments.enrolled_at')
            ->toBase()
            ->get(['enrollments.id', 'enrollments.course_class_id', 'enrollments.payment_status', 'enrollments.status', 'enrollments.enrolled_at', 'enrollments.dropped_at', 'course_classes.name as class_name', 'courses.name as course_name'])
            ->all();

        // 各课程剩余课次 + 近期课次流水
        $credits = StudentCourseCredit::query()
            ->join('courses', 'courses.id', '=', 'student_course_credits.course_id')
            ->where('student_course_credits.student_id', $student->id)
            ->where('student_course_credits.lesson_credit', '>', 0)
            ->orderByDesc('student_course_credits.lesson_credit')
            ->toBase()
            ->get(['student_course_credits.course_id', 'student_course_credits.lesson_credit', 'courses.name as course_name'])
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

        return Inertia::render('student/Show', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'gender' => $student->gender->label(),
                'birth_date' => $student->birth_date?->format('Y-m-d'),
                'age' => $student->age,
                'school_name' => $student->school?->name,
                'grade' => $student->grade,
                'class_name' => $student->class_name,
                'community_name' => $student->community?->name,
                'address' => $student->address,
                'parent_name' => $student->parent_name,
                'parent_phone' => $student->parent_phone,
                'parent_relation' => $student->parent_relation->label(),
                'source' => $student->source->label(),
                'remark' => $student->remark,
                'tag' => $this->tags->resolve($student)->label(),
            ],
            'enrollments' => array_map(fn (object $row): array => [
                'id' => (int) $row->id,
                'course_class_id' => (int) $row->course_class_id,
                'class_name' => $row->class_name,
                'course_name' => $row->course_name,
                'payment_status' => PaymentStatus::from($row->payment_status)->label(),
                'status' => EnrollmentStatus::from($row->status)->label(),
                'status_value' => $row->status,
                'enrolled_at' => $row->enrolled_at,
                'dropped_at' => $row->dropped_at,
            ], $enrollmentRows),
            'credits' => array_map(fn (object $row): array => [
                'course_id' => (int) $row->course_id,
                'course_name' => $row->course_name,
                'lesson_credit' => (int) $row->lesson_credit,
            ], $credits),
            'creditLedgers' => array_map(fn (object $row): array => [
                'id' => (int) $row->id,
                'type' => $row->type,
                'lessons_delta' => (int) $row->lessons_delta,
                'remark' => $row->remark,
                'created_at' => $row->created_at instanceof Carbon
                    ? $row->created_at->format('Y-m-d')
                    : (string) $row->created_at,
                'course_name' => $row->course_name,
                'class_name' => $row->class_name,
            ], $ledgers),
            'examResults' => $this->examResultRows($student),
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
