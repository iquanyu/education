<?php

namespace App\Http\Controllers\Admin\Examination;

use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * 考试知识点分类（老仓 ExamSkillCategoryController 移植；分类下有条目拒删）。
 */
class SkillCategoryController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * 验证字段中文名——分类的 name 是分类名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '分类名称',
            'sort' => '排序',
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ExamSkillCategory::class);

        $validated = Validator::validate($request->all(), self::rules(), [], self::attributes());
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        $category = ExamSkillCategory::query()->create($validated);

        OperationLogService::logCreate(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "创建考试知识点分类：{$category->name}",
            $category,
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '分类创建成功']);
    }

    public function update(Request $request, ExamSkillCategory $skillCategory): RedirectResponse
    {
        $this->authorize('update', $skillCategory);

        $validated = Validator::validate($request->all(), self::rules(), [], self::attributes());
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        $oldValues = $skillCategory->toArray();
        $skillCategory->update($validated);

        OperationLogService::logUpdate(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "更新考试知识点分类：{$skillCategory->name}",
            $skillCategory,
            $oldValues,
            $skillCategory->toArray(),
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '分类更新成功']);
    }

    public function destroy(ExamSkillCategory $skillCategory): RedirectResponse
    {
        $this->authorize('delete', $skillCategory);

        if ($skillCategory->skillItems()->exists()) {
            return redirect()->back()
                ->with('toast', ['type' => 'error', 'message' => '分类下仍有知识点，无法删除']);
        }

        $oldValues = $skillCategory->toArray();
        $name = $skillCategory->name;
        $skillCategory->delete();

        OperationLogService::logDelete(
            OperationLog::MODULE_EXAM_SKILL_ITEM,
            "删除考试知识点分类：{$name}",
            null,
            $oldValues,
        );

        return redirect()->back()
            ->with('toast', ['type' => 'success', 'message' => '分类删除成功']);
    }
}
