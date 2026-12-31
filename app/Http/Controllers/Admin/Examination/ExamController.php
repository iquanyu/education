<?php

namespace App\Http\Controllers\Admin\Examination;

use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Policies\ExamPolicy;
use App\Domain\Examination\Services\EssayTopicStatsService;
use App\Domain\Examination\Services\ExamResultEntryService;
use App\Domain\Examination\Services\ExamService;
use App\Domain\Scheduling\Models\CourseClass;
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
 * 考试管理 + 成绩录入（老仓 ExamController 移植；P1-3 越权修复：teacher 录成绩
 * 仅限本班，校区按校+年级路径限 admin/staff）。
 */
class ExamController extends Controller
{
    public function __construct(
        protected ExamService $exams,
        protected ExamResultEntryService $resultEntry,
        protected EssayTopicStatsService $topicStats,
    ) {}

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

    /**
     * 成绩录入校验规则（老仓 StoreExamResultRequest 移植；score>total 在
     * validateResults 里逐行比对）。
     *
     * @return array<string, mixed>
     */
    /**
     * 验证字段中文名——考试的 name 是考试名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '考试名称',
            'exam_date' => '考试日期',
            'exam_type' => '考试类型',
            'essay_topics' => '作文题目',
            'essay_topics.*.school_id' => '学校',
            'essay_topics.*.grade' => '年级',
            'essay_topics.*.topic' => '作文题目',
            'skill_items_by_grade' => '技能知识点',
        ];
    }

    /**
     * 成绩录入校验规则（老仓 StoreExamResultRequest 移植；score>total 在
     * validateResults 里逐行比对）。
     *
     * @return array<string, mixed>
     */
    public static function resultRules(): array
    {
        return [
            'course_class_id' => ['nullable', 'integer', 'exists:course_classes,id'],
            'results' => ['required', 'array', 'min:1'],
            'results.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'results.*.score' => ['required', 'numeric', 'min:0'],
            'results.*.total_score' => ['required', 'numeric', 'min:1'],
            'results.*.remark' => ['nullable', 'string'],
            'continue' => ['sometimes', 'boolean'],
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

    public function topicStats(Request $request): Response
    {
        $this->authorize('viewAny', Exam::class);

        return Inertia::render('exams/TopicStats', $this->topicStats->getTopicFrequencyStats($request));
    }

    public function show(Exam $exam): Response
    {
        $this->authorize('view', $exam);

        return Inertia::render('exams/Show', $this->exams->getExamDetail($exam));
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

        return redirect()->route('admin.exams.show', $exam)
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

        return redirect()->route('admin.exams.show', $exam)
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
     * 成绩录入页（双轨：培训班 class_id / 校区 school_id+grade）。
     */
    public function createResult(Request $request, Exam $exam): Response
    {
        $this->authorizeResultEntry($request);

        return Inertia::render('exams/Results/Create', $this->exams->getResultCreateData($exam, $request));
    }

    public function storeResult(Request $request, Exam $exam): RedirectResponse
    {
        $validated = $this->validateResults($request);
        $this->authorizeResultEntry($request, $validated['course_class_id'] ?? null);

        $this->resultEntry->storeResults($exam, $validated);

        if ($request->boolean('continue')) {
            return redirect()
                ->route('admin.exams.results.create', $exam)
                ->with('toast', ['type' => 'success', 'message' => '成绩已保存，可继续选择下一班录入']);
        }

        return redirect()->route('admin.exams.show', $exam)
            ->with('toast', ['type' => 'success', 'message' => '成绩录入成功']);
    }

    /**
     * P1-3 越权守卫：培训班路径 admin/staff 全量、teacher 仅本班；
     * 校区路径（无 course_class_id）admin/staff only。
     *
     * 注意不能走 $this->authorize('recordResultsForClass', $class)——Gate 按
     * 模型类解析会把 CourseClass 派给 ClassPolicy（方法不存在即 403），须直调 ExamPolicy。
     */
    protected function authorizeResultEntry(Request $request, ?int $courseClassId = null): void
    {
        $classId = $courseClassId ?? $request->input('course_class_id');

        if ($classId !== null && $classId !== '') {
            $class = CourseClass::query()->findOrFail((int) $classId);

            if (! (new ExamPolicy)->recordResultsForClass($request->user(), $class)) {
                abort(403);
            }

            return;
        }

        // 无目标班 = 校区按校+年级录入（storeResult 无 course_class_id）或入口页
        $this->authorize('recordResultsSchool', Exam::class);
    }

    /**
     * 成绩校验 + score>total 逐行比对（老仓闭包规则移植）。
     *
     * @return array<string, mixed>
     */
    protected function validateResults(Request $request): array
    {
        $validated = Validator::validate($request->all(), self::resultRules(), [
            'results.required' => '请至少填写一名学员的成绩',
            'results.min' => '请至少填写一名学员的成绩',
        ]);

        $validator = Validator::make($validated, []);

        foreach ($validated['results'] as $index => $row) {
            if ((float) $row['score'] > (float) $row['total_score']) {
                $validator->errors()->add("results.{$index}.score", '得分不能超过总分');
            }
        }

        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }

        return $validated;
    }

    /**
     * 校验 + 跨字段唯一性守卫（防 unique 索引 500，老仓 FormRequest after() 移植）。
     *
     * @return array<string, mixed>
     */
    protected function validateExam(Request $request, ?int $ignoreExamId = null): array
    {
        $validated = Validator::validate($request->all(), self::rules($ignoreExamId), [], self::attributes());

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
