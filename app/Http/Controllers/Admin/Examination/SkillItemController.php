<?php

namespace App\Http\Controllers\Admin\Examination;

use App\Domain\Examination\Models\ExamSkillItem;
use App\Domain\Examination\Services\ExamSkillItemService;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Student\Data\SchoolStage;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 考试知识点管理（老仓 ExamSkillItemController 移植；统计逻辑在 ExamSkillItemService）。
 */
class SkillItemController extends Controller
{
    public function __construct(protected ExamSkillItemService $skillItems) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(?int $ignoreItemId = null): array
    {
        $gradeVocabulary = array_merge(
            ...array_map(fn (SchoolStage $stage): array => $stage->grades(), SchoolStage::cases()),
        );

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('exam_skill_items', 'name')
                    ->when($ignoreItemId !== null, fn ($rule) => $rule->ignore($ignoreItemId))
                    ->where('exam_skill_category_id', request()->input('exam_skill_category_id')),
            ],
            'exam_skill_category_id' => ['required', 'integer', 'exists:exam_skill_categories,id'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'grades' => ['nullable', 'array'],
            'grades.*' => ['string', Rule::in($gradeVocabulary)],
        ];
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ExamSkillItem::class);

        return Inertia::render('exams/SkillItems/Index', $this->skillItems->getIndexData($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ExamSkillItem::class);

        $validated = $this->validateItem($request);
        $grades = $validated['grades'] ?? [];
        unset($validated['grades']);
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        $item = ExamSkillItem::query()->create($validated);
        $item->syncGrades($grades);
        $item->load(['category:id,name', 'gradeLinks']);

        OperationLogService::logCreate(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "创建考试知识点：{$item->category->name} · {$item->name}",
            $item,
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '知识点创建成功']);
    }

    public function update(Request $request, ExamSkillItem $skillItem): RedirectResponse
    {
        $this->authorize('update', $skillItem);

        $validated = $this->validateItem($request, $skillItem->id);
        $grades = $validated['grades'] ?? [];
        unset($validated['grades']);
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        $oldValues = $skillItem->load('gradeLinks')->toArray();
        $oldValues['grades'] = $skillItem->associatedGrades();
        $skillItem->update($validated);
        $skillItem->syncGrades($grades);
        $skillItem->load(['category:id,name', 'gradeLinks']);

        OperationLogService::logUpdate(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "更新考试知识点：{$skillItem->category->name} · {$skillItem->name}",
            $skillItem,
            $oldValues,
            [
                ...$skillItem->toArray(),
                'grades' => $skillItem->associatedGrades(),
            ],
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '知识点更新成功']);
    }

    public function destroy(ExamSkillItem $skillItem): RedirectResponse
    {
        $this->authorize('delete', $skillItem);

        $skillItem->load('category:id,name');
        $oldValues = $skillItem->toArray();
        $label = $skillItem->category->name.' · '.$skillItem->name;

        $skillItem->exams()->detach();
        $skillItem->delete();

        OperationLogService::logDelete(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "删除考试知识点：{$label}",
            null,
            $oldValues,
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '知识点删除成功']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateItem(Request $request, ?int $ignoreItemId = null): array
    {
        return Validator::validate($request->all(), self::rules($ignoreItemId), [
            'name.unique' => '同一分类下已有同名知识点',
            'grades.*.in' => '关联年级无效',
        ], [
            'name' => '知识点名称',
            'exam_skill_category_id' => '所属分类',
            'sort' => '排序',
            'grades' => '关联年级',
        ]);
    }
}
