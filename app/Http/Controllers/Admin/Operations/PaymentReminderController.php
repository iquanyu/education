<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Services\PaymentReminderService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 催费提醒动作（欠费名单行内：催缴留痕 / 展期 / 文案复制；admin/staff）。
 */
class PaymentReminderController extends Controller
{
    public function __construct(protected PaymentReminderService $reminders) {}

    public function remind(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $class = CourseClass::query()->findOrFail((int) $validated['course_class_id']);

        $this->reminders->remind($student, $class, $request->user(), $validated['note'] ?? null);

        return back()->with('success', '催缴已记录，请用文案联系家长');
    }

    public function extend(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'promised_due_date' => ['required', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $class = CourseClass::query()->findOrFail((int) $validated['course_class_id']);

        $this->reminders->extend(
            $student,
            $class,
            $request->user(),
            $validated['promised_due_date'],
            $validated['note'] ?? null,
        );

        return back()->with('success', '已展期并写入催缴记录');
    }

    /**
     * 催缴文案（前端复制给家长）。
     */
    public function clipboard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $class = CourseClass::query()->findOrFail((int) $validated['course_class_id']);

        return response()->json([
            'text' => $this->reminders->clipboardText($student, $class),
        ]);
    }
}
