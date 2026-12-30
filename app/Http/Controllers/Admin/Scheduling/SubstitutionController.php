<?php

namespace App\Http\Controllers\Admin\Scheduling;

use App\Domain\Scheduling\Actions\AssignSubstitution;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 代课（admin/staff 专属；重构方案 §2.5 能力矩阵）。
 */
class SubstitutionController extends Controller
{
    public function __construct(
        protected AssignSubstitution $assign,
    ) {}

    public function store(Request $request, CourseClass $class): RedirectResponse
    {
        $this->authorize('update', $class);

        $validated = $request->validate([
            'class_date' => ['required', 'date'],
            'substitute_teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->assign->execute($class, $request->user(), $validated);

        return back()->with('toast', ['type' => 'success', 'message' => '代课已安排']);
    }
}
