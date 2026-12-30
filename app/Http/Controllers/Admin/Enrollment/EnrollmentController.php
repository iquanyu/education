<?php

namespace App\Http\Controllers\Admin\Enrollment;

use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Enrollment\Services\EnrollmentService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 报名动作（挂在班级/报名两个资源下，写操作 admin/staff）。
 */
class EnrollmentController extends Controller
{
    public function __construct(
        protected EnrollmentService $service,
        protected CreditLedgerService $credits,
    ) {}

    /**
     * 报名（intent=enroll）或试听（intent=trial）。
     */
    public function store(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('enroll', Enrollment::class);

        $validated = $request->validate(EnrollmentService::enrollRules());

        $this->service->enroll($class, $validated);

        $message = $validated['intent'] === 'trial' ? '试听登记成功' : '报名成功';

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * 报名候选学员搜索（排除已在本班的，报名对话框用）。
     */
    public function candidates(Request $request, CourseClass $class): JsonResponse
    {
        $this->authorize('enroll', Enrollment::class);

        $search = trim((string) $request->input('search'));

        $students = Student::query()
            ->whereNotIn('id', Enrollment::query()
                ->where('course_class_id', $class->id)
                ->select('student_id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q2) => $q2
                ->where('name', 'like', "%{$search}%")
                ->orWhere('parent_phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'grade'])
            ->map(fn (Student $student) => [
                'value' => $student->id,
                'label' => $student->name,
                'grade' => $student->grade,
            ])
            ->values();

        return response()->json(['students' => $students]);
    }

    public function confirm(Request $request, Enrollment $enrollment): RedirectResponse
    {
        $this->authorize('confirm', $enrollment);

        $this->service->confirm($enrollment, $request->all());

        return back()->with('toast', ['type' => 'success', 'message' => '已确认报名']);
    }

    public function destroy(Request $request, Enrollment $enrollment): RedirectResponse
    {
        $this->authorize('drop', $enrollment);

        $this->service->drop($enrollment, $request->all());

        return back()->with('toast', ['type' => 'success', 'message' => '已退班（留痕）']);
    }

    public function transfer(Request $request): RedirectResponse
    {
        $this->authorize('transfer', Enrollment::class);

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'from_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'to_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'effective_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $fromClass = CourseClass::query()->findOrFail((int) $validated['from_class_id']);
        $toClass = CourseClass::query()->findOrFail((int) $validated['to_class_id']);

        $this->service->transfer($student, $fromClass, $toClass, Auth::user(), $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '转班成功']);
    }

    /**
     * 转班预览：跨课程显示将结转的课次余额与源班考勤概况。
     */
    public function transferPreview(Request $request): JsonResponse
    {
        $this->authorize('transfer', Enrollment::class);

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'from_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'to_class_id' => ['required', 'integer', 'exists:course_classes,id', 'different:from_class_id'],
        ]);

        $fromClass = CourseClass::with('course:id,name')
            ->findOrFail((int) $validated['from_class_id']);
        $toClass = CourseClass::with('course:id,name')
            ->findOrFail((int) $validated['to_class_id']);
        $student = Student::query()->findOrFail((int) $validated['student_id']);

        $sameCourse = (int) $fromClass->course_id === (int) $toClass->course_id;

        return response()->json([
            'same_course' => $sameCourse,
            'lessons_to_move' => $sameCourse
                ? 0
                : $this->credits->balanceFor((int) $student->id, (int) $fromClass->course_id),
            'from_class' => [
                'id' => (int) $fromClass->id,
                'name' => $fromClass->name,
                'course_name' => $fromClass->course->name ?? '',
            ],
            'to_class' => [
                'id' => (int) $toClass->id,
                'name' => $toClass->name,
                'course_name' => $toClass->course->name ?? '',
            ],
        ]);
    }
}
