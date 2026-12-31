<?php

namespace App\Domain\Examination\Services;

use App\Domain\Directory\Models\School;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamEssayTopic;
use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Examination\Models\ExamSkillItem;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Student\Data\SchoolStage;
use App\Domain\Student\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 考试服务（老仓 ExamService 移植；在读口径适配：新仓无 students.status，
 * 「在读」= 存在 active 报名——未成单学员不进考试花名册与表单选项）。
 */
class ExamService
{
    /**
     * 列表筛选（search/exam_type/date range，按考试日期倒序）。
     *
     * @return array<string, mixed>
     */
    public function getExamsWithFilters(Request $request): array
    {
        $query = Exam::query()
            ->withCount(['examResults', 'essayTopics'])
            ->withAvg('examResults', 'score')
            ->when($request->search, function ($q) use ($request): void {
                $q->where('name', 'like', "%{$request->search}%");
            })
            ->when($request->filled('exam_type') && $request->exam_type !== 'all', function ($q) use ($request): void {
                $q->where('exam_type', $request->exam_type);
            })
            ->when($request->date_from, function ($q) use ($request): void {
                $q->where('exam_date', '>=', $request->date_from);
            })
            ->when($request->date_to, function ($q) use ($request): void {
                $q->where('exam_date', '<=', $request->date_to);
            })
            ->orderBy('exam_date', 'desc');

        $exams = $query->paginate((int) $request->input('per_page', 15))->withQueryString();

        $exams->getCollection()->transform(function (Exam $exam): array {
            return [
                'id' => $exam->id,
                'name' => $exam->name,
                'display_name' => $exam->display_name,
                'half_year_label' => $exam->half_year_label,
                'exam_date' => $exam->exam_date->format('Y-m-d'),
                'exam_type' => $exam->exam_type->value,
                'exam_type_label' => $exam->exam_type_label,
                'is_term_default' => in_array($exam->exam_type, [ExamType::Midterm, ExamType::Final], true),
                'results_count' => $exam->exam_results_count,
                'essay_topics_count' => $exam->essay_topics_count,
                'results_avg_score' => $exam->exam_results_avg_score !== null ? round((float) $exam->exam_results_avg_score, 2) : null,
                'created_at' => $exam->created_at?->format('Y-m-d H:i'),
            ];
        });

        return [
            'exams' => $exams,
            'examTypeOptions' => ExamType::options(),
        ];
    }

    /**
     * 表单选项：只列有在读学员的学校与年级（编辑时并入已保存的）。
     *
     * @return array<string, mixed>
     */
    public function getExamFormOptions(?Exam $exam = null): array
    {
        $active = Student::query()
            ->select('students.id')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 'students.id')
                    ->where('enrollments.status', EnrollmentStatus::Active->value);
            });

        $schoolIds = Student::query()
            ->whereIn('id', $active)
            ->whereNotNull('school_id')
            ->distinct()
            ->pluck('school_id');

        $gradesWithStudents = Student::query()
            ->whereIn('id', $active)
            ->whereNotNull('grade')
            ->where('grade', '!=', '')
            ->distinct()
            ->pluck('grade')
            ->all();

        if ($exam !== null) {
            $exam->loadMissing(['essayTopics', 'skillItems.category']);
            $schoolIds = $schoolIds
                ->merge($exam->essayTopics->pluck('school_id'))
                ->unique()
                ->values();
            $gradesWithStudents = array_values(array_unique([
                ...$gradesWithStudents,
                ...$exam->essayTopics->pluck('grade')->all(),
            ]));
        }

        return [
            'schools' => School::query()
                ->whereIn('id', $schoolIds)
                ->orderBy('name')
                ->get(['id', 'name', 'type'])
                ->map(fn (School $school): array => [
                    'id' => $school->id,
                    'name' => $school->name,
                    'type' => $school->type->value,
                ])
                ->values()
                ->all(),
            'grades' => collect($gradesWithStudents)
                ->sortBy(fn (string $grade): int => self::gradeOrder($grade))
                ->values()
                ->all(),
            'gradesBySchoolType' => $this->gradesBySchoolType(),
            'examTypeOptions' => ExamType::options(),
            'skillItems' => $this->skillItemOptions(),
            'skillCategories' => ExamSkillCategory::query()
                ->orderBy('sort')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (ExamSkillCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function createExam(array $validated): Exam
    {
        return DB::transaction(function () use ($validated): Exam {
            $topics = $validated['essay_topics'] ?? [];
            $skillItemsByGrade = $this->normalizeSkillItemsByGrade($validated['skill_items_by_grade'] ?? []);
            unset($validated['essay_topics'], $validated['skill_items_by_grade']);

            $exam = Exam::create($validated);
            $this->syncEssayTopics($exam, $topics);
            $this->syncSkillItems($exam, $skillItemsByGrade);

            OperationLogService::logCreate(
                OperationLog::MODULE_EXAM,
                "创建考试【{$exam->name}】",
                $exam,
                [
                    ...$validated,
                    'essay_topics' => $topics,
                    'skill_items_by_grade' => $skillItemsByGrade,
                ],
            );

            return $exam;
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateExam(Exam $exam, array $validated): Exam
    {
        return DB::transaction(function () use ($exam, $validated): Exam {
            $exam->loadMissing(['essayTopics', 'skillItems']);
            $oldValues = [
                'name' => $exam->name,
                'exam_date' => $exam->exam_date->toDateString(),
                'exam_type' => $exam->exam_type->value,
                'essay_topics' => $exam->essayTopics
                    ->map(fn (ExamEssayTopic $topic): array => [
                        'school_id' => $topic->school_id,
                        'grade' => $topic->grade,
                        'topic' => $topic->topic,
                    ])
                    ->values()
                    ->all(),
                'skill_items_by_grade' => $this->skillItemsByGradePayload($exam),
            ];
            $topics = $validated['essay_topics'] ?? [];
            $skillItemsByGrade = $this->normalizeSkillItemsByGrade($validated['skill_items_by_grade'] ?? []);
            unset($validated['essay_topics'], $validated['skill_items_by_grade']);

            $exam->update($validated);
            $this->syncEssayTopics($exam, $topics);
            $this->syncSkillItems($exam, $skillItemsByGrade);

            OperationLogService::logUpdate(
                OperationLog::MODULE_EXAM,
                "更新考试【{$exam->name}】",
                $exam,
                $oldValues,
                [
                    ...$validated,
                    'essay_topics' => $topics,
                    'skill_items_by_grade' => $skillItemsByGrade,
                ],
            );

            return $exam;
        });
    }

    public function deleteExam(Exam $exam): void
    {
        DB::transaction(function () use ($exam): void {
            $examName = $exam->name;
            $oldValues = [
                'name' => $exam->name,
                'exam_date' => $exam->exam_date->toDateString(),
                'exam_type' => $exam->exam_type->value,
                'results_count' => $exam->examResults()->count(),
                'essay_topics_count' => $exam->essayTopics()->count(),
            ];

            $exam->delete();

            OperationLogService::logDelete(
                OperationLog::MODULE_EXAM,
                "删除考试【{$examName}】",
                $exam,
                $oldValues,
            );
        });
    }

    /**
     * 编辑页载荷（exam + 表单选项）。
     *
     * @return array<string, mixed>
     */
    public function getExamForEdit(Exam $exam): array
    {
        $exam->load(['essayTopics.school:id,name', 'skillItems.category:id,name']);

        return [
            'exam' => [
                'id' => $exam->id,
                'name' => $exam->name,
                'display_name' => $exam->display_name,
                'half_year_label' => $exam->half_year_label,
                'exam_date' => $exam->exam_date->format('Y-m-d'),
                'exam_type' => $exam->exam_type->value,
                'essay_topics' => $exam->essayTopics
                    ->sortBy(fn (ExamEssayTopic $topic): string => $topic->school->name.'|'.$topic->grade)
                    ->values()
                    ->map(fn (ExamEssayTopic $topic): array => [
                        'school_id' => $topic->school_id,
                        'grade' => $topic->grade,
                        'topic' => $topic->topic,
                    ])
                    ->all(),
                'skill_items_by_grade' => $this->skillItemsByGradePayload($exam),
            ],
            ...$this->getExamFormOptions($exam),
        ];
    }

    /**
     * 年级在词汇表中的序号（未知排 999）。
     */
    public static function gradeOrder(string $grade): int
    {
        static $order = null;

        if ($order === null) {
            $order = [];
            foreach (SchoolStage::cases() as $stage) {
                foreach ($stage->grades() as $index => $name) {
                    $order[$name] = count($order);
                }
            }
        }

        return $order[$grade] ?? 999;
    }

    /**
     * 学段 → 年级列表（老仓 GRADES_BY_TYPE 对应物）。
     *
     * @return array<string, list<string>>
     */
    public static function gradesBySchoolType(): array
    {
        return array_reduce(
            SchoolStage::cases(),
            fn (array $carry, SchoolStage $stage): array => $carry + [$stage->value => $stage->grades()],
            [],
        );
    }

    /**
     * @param  list<array{school_id: int|string, grade: string, topic: string}>  $topics
     */
    protected function syncEssayTopics(Exam $exam, array $topics): void
    {
        $keepIds = [];

        foreach ($topics as $row) {
            $topic = $exam->essayTopics()->updateOrCreate(
                [
                    'school_id' => (int) $row['school_id'],
                    'grade' => $row['grade'],
                ],
                [
                    'topic' => $row['topic'],
                ],
            );
            $keepIds[] = $topic->id;
        }

        $exam->essayTopics()
            ->when(
                $keepIds !== [],
                fn ($query) => $query->whereNotIn('id', $keepIds),
                fn ($query) => $query,
            )
            ->delete();
    }

    /**
     * @param  list<array{grade: string, skill_item_ids: list<int>}>  $skillItemsByGrade
     */
    protected function syncSkillItems(Exam $exam, array $skillItemsByGrade): void
    {
        DB::table('exam_exam_skill_item')->where('exam_id', $exam->id)->delete();

        $now = now();
        $rows = [];

        foreach ($skillItemsByGrade as $entry) {
            $grade = $entry['grade'];

            foreach ($entry['skill_item_ids'] as $skillItemId) {
                $rows[] = [
                    'exam_id' => $exam->id,
                    'exam_skill_item_id' => $skillItemId,
                    'grade' => $grade,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($rows !== []) {
            DB::table('exam_exam_skill_item')->insert($rows);
        }
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<array{grade: string, skill_item_ids: list<int>}>
     */
    protected function normalizeSkillItemsByGrade(array $raw): array
    {
        $byGrade = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $grade = (string) ($entry['grade'] ?? '');

            if ($grade === '' || self::gradeOrder($grade) === 999) {
                continue;
            }

            $rawIds = $entry['skill_item_ids'] ?? [];
            $ids = [];

            if (is_array($rawIds)) {
                foreach ($rawIds as $rawId) {
                    $id = (int) $rawId;

                    if ($id > 0 && ! in_array($id, $ids, true)) {
                        $ids[] = $id;
                    }
                }
            }

            if ($ids === []) {
                continue;
            }

            $existing = $byGrade[$grade] ?? [];
            $byGrade[$grade] = array_values(array_unique([...$existing, ...$ids]));
        }

        $entries = [];

        foreach ($byGrade as $grade => $ids) {
            $entries[] = [
                'grade' => (string) $grade,
                'skill_item_ids' => $ids,
            ];
        }

        usort($entries, fn (array $a, array $b): int => self::gradeOrder($a['grade']) <=> self::gradeOrder($b['grade']));

        return $entries;
    }

    /**
     * @return list<array{grade: string, skill_item_ids: list<int>}>
     */
    protected function skillItemsByGradePayload(Exam $exam): array
    {
        $rows = $exam->skillItems
            ->groupBy(fn (ExamSkillItem $item): string => (string) ($item->pivot->grade ?? ''))
            ->filter(fn (Collection $items, string $grade): bool => $grade !== '')
            ->map(fn (Collection $items, string $grade): array => [
                'grade' => $grade,
                'skill_item_ids' => $items
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->pipe(fn ($ids): array => array_values($ids->all())),
            ])
            ->all();

        usort($rows, fn (array $a, array $b): int => self::gradeOrder($a['grade']) <=> self::gradeOrder($b['grade']));

        return $rows;
    }

    /**
     * @return list<array{id: int, name: string, category_id: int, category_name: string, grades: list<string>}>
     */
    protected function skillItemOptions(): array
    {
        return ExamSkillItem::query()
            ->with(['category:id,name,sort', 'gradeLinks'])
            ->orderBy('exam_skill_category_id')
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(fn (ExamSkillItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'category_id' => $item->exam_skill_category_id,
                'category_name' => $item->category->name,
                'grades' => $item->gradeLinks->pluck('grade')
                    ->sortBy(fn (string $grade): int => self::gradeOrder($grade))
                    ->pipe(fn ($grades): array => array_values($grades->all())),
            ])
            ->pipe(fn ($rows): array => array_values($rows->all()));
    }
}
