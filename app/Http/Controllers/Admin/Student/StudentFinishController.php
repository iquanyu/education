<?php

namespace App\Http\Controllers\Admin\Student;

use App\Domain\Enrollment\Actions\FinishStudent;
use App\Domain\Finishing\Models\StudentFinishReport;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentTagResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * 学员结课（老仓《状态变更操作方案》§2：preflight 并入确认页渲染）。
 */
class StudentFinishController extends Controller
{
    public function __construct(
        protected FinishStudent $finish,
        protected StudentTagResolver $tags,
    ) {}

    public function show(Student $student): Response|RedirectResponse
    {
        $this->authorize('finish', StudentFinishReport::class);

        if (StudentFinishReport::query()->where('student_id', $student->id)->exists()) {
            return redirect()->route('admin.students.index')
                ->with('toast', ['type' => 'info', 'message' => '该学员已结课离校']);
        }

        return Inertia::render('student/Finish', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'parent_name' => $student->parent_name,
            ],
            'preflight' => $this->finish->preflight($student),
        ]);
    }

    public function store(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('finish', StudentFinishReport::class);

        $validated = $request->validate([
            'confirm' => ['required', 'accepted'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $report = $this->finish->finish(
                $student,
                $request->user(),
                [],
                $validated['remark'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        $balances = $report->balances_snapshot ?? [];

        return redirect()->route('admin.students.index')
            ->with('toast', ['type' => 'success', 'message' => '学员已结课离校：结算 '.count($report->enrollments_snapshot ?? []).' 条报名，保留余额 '.array_sum(array_column($balances, 'lessons')).' 节']);
    }
}
