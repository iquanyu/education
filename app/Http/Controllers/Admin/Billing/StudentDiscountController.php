<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Models\StudentDiscount;
use App\Domain\Billing\Services\StudentDiscountService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 学员个人优惠管理（财务组页面）。
 */
class StudentDiscountController extends Controller
{
    public function __construct(
        protected StudentDiscountService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        return Inertia::render('billing/StudentDiscounts', [
            'discounts' => $this->service->list(),
            'students' => $this->studentOptions(),
            'classes' => $this->classOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $this->validated($request);

        try {
            $this->service->store($validated);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '学员优惠创建成功']);
    }

    public function update(Request $request, StudentDiscount $student_discount): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $this->validated($request);

        try {
            $this->service->update($student_discount, $validated);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '学员优惠更新成功']);
    }

    public function destroy(Request $request, StudentDiscount $student_discount): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $this->service->destroy($student_discount);

        return back()->with('toast', ['type' => 'success', 'message' => '学员优惠删除成功']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'course_class_id' => ['nullable', 'integer', 'exists:course_classes,id'],
            'discount_type' => ['required', 'in:none,fixed,percent'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'discount_note' => ['nullable', 'string', 'max:200'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function studentOptions(): array
    {
        $rows = Student::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Student $student): array => ['id' => (int) $student->id, 'name' => $student->name])
            ->all();

        return array_values($rows);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function classOptions(): array
    {
        $rows = CourseClass::query()->orderBy('id')->get(['id', 'name'])
            ->map(fn (CourseClass $class): array => ['id' => (int) $class->id, 'name' => $class->name])
            ->all();

        return array_values($rows);
    }
}
