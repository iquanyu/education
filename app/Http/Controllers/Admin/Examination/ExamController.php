<?php

namespace App\Http\Controllers\Admin\Examination;

use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Services\ExamService;
use App\Domain\Student\Data\SchoolStage;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 考试管理（老仓 ExamController 移植；成绩录入动作在切片 2 加入）。
 */
class ExamController extends Controller
{
    public function __construct(protected ExamService $exams) {}

    /**
     * 静态校验规则（Store/Update 共用；update 时唯一性排除自身）。
     *
     * @return array<string, mixed>
     */
    public static function rules(?int $ignoreExamId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'exam_date' => ['required', 'date'],
            'exam_type' => ['required', Rule::enum(ExamType::class)],
            'essay_topics' => ['nullable', 'array'],
            'essay_topics.*.school_id' => ['required', 'integer', 'exists:schools,id'],
            'essay_topics.*.grade' => ['required', 'string', Rule::in(self::gradeVocabulary())],
            'essay_topics.*.topic' => ['required', 'string', 'max:2000'],
            'skill_items_by_grade' => ['nullable', 'array'],
            'skill_items_by_grade.*.grade' => ['required', 'string', Rule::in(self::gradeVocabulary())],
            'skill_items_by_grade.*.skill_item_ids' => ['nullable', 'array'],
            'skill_items_by_grade.*.skill_item_ids.*' => ['integer', 'exists:exam_skill_items,id'],
        ];
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Exam::class);

        return Inertia::render('exams/Index', [
            ...$this->exams->getExamsWithFilters($request),
            'filters' => $request->only(['search', 'exam_type', 'date_from', 'date_to']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Exam::class);

        return Inertia::render('exams/Create', $this->exams->getExamFormOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Exam::class);

        $validated = $this->validateExam($request);

        $exam = $this->exams->createExam($validated);

        // 切片 2 建成考试详情页后改跳 admin.exams.show
        return redirect()->route('admin.exams.index')
            ->with('toast', ['type' => 'success', 'message' => '考试创建成功']);
    }

    public function edit(Exam $exam): Response
    {
        $this->authorize('update', $exam);

        return Inertia::render('exams/Edit', $this->exams->getExamForEdit($exam));
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $this->authorize('update', $exam);

        $validated = $this->validateExam($request, $exam->id);

        $this->exams->updateExam($exam, $validated);

        // 切片 2 建成考试详情页后改跳 admin.exams.show
        return redirect()->route('admin.exams.index')
            ->with('toast', ['type' => 'success', 'message' => '考试更新成功']);
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        $this->authorize('delete', $exam);

        $this->exams->deleteExam($exam);

        return redirect()->route('admin.exams.index')
            ->with('toast', ['type' => 'success', 'message' => '考试删除成功']);
    }

    /**
     * 校验 + 跨字段唯一性守卫（防 unique 索引 500，老仓 FormRequest after() 移植）。
     *
     * @return array<string, mixed>
     */
    protected function validateExam(Request $request, ?int $ignoreExamId = null): array
    {
        $validated = Validator::validate($request->all(), self::rules($ignoreExamId));

        $validator = Validator::make($validated, []);

        // 同类型同日期唯一
        $duplicate = Exam::query()
            ->where('exam_type', $validated['exam_type'])
            ->whereDate('exam_date', $validated['exam_date'])
            ->when($ignoreExamId !== null, fn ($query) => $query->whereKeyNot($ignoreExamId))
            ->exists();

        if ($duplicate) {
            $validator->errors()->add('exam_type', '该考试类型在所选日期已存在，请更换类型或日期');
        }

        // 同考同校同年级作文题唯一（报错落在重复行自身，老仓 after() 口径）
        $seen = [];

        foreach ($validated['essay_topics'] ?? [] as $index => $row) {
            $key = $row['school_id'].'|'.$row['grade'];

            if (isset($seen[$key])) {
                $validator->errors()->add("essay_topics.{$index}.grade", '同一考试下同一学校与年级只能有一条作文题目');
            }

            $seen[$key] = true;
        }

        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }

        return $validated;
    }

    /**
     * 年级词汇表（SchoolStage 15 年级）。
     *
     * @return list<string>
     */
    protected static function gradeVocabulary(): array
    {
        return array_merge(
            ...array_map(fn (SchoolStage $stage): array => $stage->grades(), SchoolStage::cases()),
        );
    }
}
