<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Services\DiscountRuleService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 优惠规则管理（财务组页面）。
 */
class DiscountRuleController extends Controller
{
    public function __construct(
        protected DiscountRuleService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        return Inertia::render('billing/DiscountRules', [
            'rules' => $this->service->list(),
            'courses' => $this->courseOptions(),
            'classes' => $this->classOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['required', 'in:fixed,percent'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'tax_base' => ['required', 'in:list_price,receivable'],
            'scope' => ['required', 'in:global,course,class'],
            'scope_id' => ['nullable', 'integer'],
            'max_usage' => ['nullable', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $this->service->store($validated);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '优惠规则创建成功']);
    }

    public function update(Request $request, DiscountRule $discount_rule): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['required', 'in:fixed,percent'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'tax_base' => ['required', 'in:list_price,receivable'],
            'scope' => ['required', 'in:global,course,class'],
            'scope_id' => ['nullable', 'integer'],
            'max_usage' => ['nullable', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $this->service->update($discount_rule, $validated);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '优惠规则更新成功']);
    }

    public function destroy(Request $request, DiscountRule $discount_rule): RedirectResponse
    {
        $request->user()->canManageOperations() || abort(403);

        try {
            $this->service->destroy($discount_rule);
        } catch (ValidationException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '优惠规则删除成功']);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function courseOptions(): array
    {
        $rows = Course::query()->orderBy('id')->get(['id', 'name'])
            ->map(fn (Course $course): array => ['id' => (int) $course->id, 'name' => $course->name])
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
