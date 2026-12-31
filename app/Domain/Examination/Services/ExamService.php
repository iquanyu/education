<?php

namespace App\Domain\Examination\Services;

use App\Domain\Directory\Models\School;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamEssayTopic;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Examination\Models\ExamSkillItem;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Data\SchoolStage;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Builder;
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
     * 在读学员查询（新仓无 students.status：在读 = 存在 active 报名）。
     *
     * @return Builder<Student>
     */
    protected function activeStudentsQuery(): Builder
    {
        return Student::query()
            ->select('students.id')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 'students.id')
                    ->where('enrollments.status', EnrollmentStatus::Active->value);
            });
    }

    /**
     * 表单选项：只列有在读学员的学校与年级（编辑时并入已保存的）。
     *
     * @return array<string, mixed>
     */
    public function getExamFormOptions(?Exam $exam = null): array
    {
        $active = $this->activeStudentsQuery();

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
     * 考试详情（老仓 getExamDetail 移植：全员花名册含未录入、五档互斥分布、
     * pass_rate 分母 = 全部在读学员）。
     *
     * @return array<string, mixed>
     */
    public function getExamDetail(Exam $exam): array
    {
        $exam->load([
            'examResults.student:id,name,school_id,grade',
            'essayTopics.school:id,name',
            'skillItems.category:id,name,sort',
        ]);

        $topicsByKey = $exam->essayTopics->keyBy(
            fn (ExamEssayTopic $topic): string => $topic->school_id.'|'.$topic->grade,
        );

        $resultsByStudentId = $exam->examResults->keyBy('student_id');

        /** @var Collection<int, Student> $activeStudents */
        $activeStudents = Student::query()
            ->whereIn('id', $this->activeStudentsQuery())
            ->orderBy('name')
            ->get(['id', 'name', 'school_id', 'grade']);

        $essayTopics = $exam->essayTopics
            ->sortBy(fn (ExamEssayTopic $topic): string => $topic->school->name.'|'.$topic->grade)
            ->pipe(fn ($topics): array => array_values($topics
                ->map(fn (ExamEssayTopic $topic): array => [
                    'id' => $topic->id,
                    'school_id' => $topic->school_id,
                    'school_name' => $topic->school->name,
                    'grade' => $topic->grade,
                    'topic' => $topic->topic,
                ])
                ->all()));

        $skillItems = $exam->skillItems
            ->pipe(fn ($items): array => array_values($items
                ->sortBy(fn (ExamSkillItem $item): string => self::gradeOrder((string) ($item->pivot->grade ?? '')).'|'.$item->category->sort.'|'.$item->category->name.'|'.$item->sort.'|'.$item->name)
                ->map(fn (ExamSkillItem $item): array => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'category_id' => $item->exam_skill_category_id,
                    'category_name' => $item->category->name,
                    'grade' => (string) ($item->pivot->grade ?? ''),
                ])
                ->all()));

        $results = $activeStudents->map(function (Student $student) use ($resultsByStudentId, $topicsByKey): array {
            $matched = $topicsByKey->get($student->school_id.'|'.$student->grade);
            $result = $resultsByStudentId->get($student->id);

            $row = [
                'id' => null,
                'score' => null,
                'total_score' => null,
                'percentage' => null,
                'grade' => null,
                'grade_label' => null,
                'trend' => null,
                'remark' => null,
                'essay_topic' => $matched?->topic,
                'recorded' => false,
                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'school_id' => $student->school_id,
                    'grade' => $student->grade,
                ],
            ];

            if ($result instanceof ExamResult) {
                $row['id'] = $result->id;
                $row['score'] = $result->score;
                $row['total_score'] = $result->total_score;
                $row['percentage'] = $result->percentage;
                $row['grade'] = $result->grade;
                $row['grade_label'] = $result->grade_label;
                $row['trend'] = $result->trend;
                $row['remark'] = $result->remark;
                $row['recorded'] = true;
            }

            return $row;
        })
            // 已录入按得分率/分数降序，未录入垫底，同分按姓名。
            ->sort(function (array $left, array $right): int {
                if ($left['recorded'] !== $right['recorded']) {
                    return $left['recorded'] ? -1 : 1;
                }

                if ($left['recorded']) {
                    $byPercentage = (float) ($right['percentage'] ?? 0) <=> (float) ($left['percentage'] ?? 0);
                    if ($byPercentage !== 0) {
                        return $byPercentage;
                    }

                    $byScore = (float) ($right['score'] ?? 0) <=> (float) ($left['score'] ?? 0);
                    if ($byScore !== 0) {
                        return $byScore;
                    }
                }

                return strcmp($left['student']['name'], $right['student']['name']);
            })
            ->pipe(fn ($rows): array => array_values($rows->all()));

        $recordedResults = array_values(array_filter($results, fn (array $row): bool => $row['recorded']));
        $resultCount = count($recordedResults);
        $expectedStudents = $activeStudents->count();
        $passPercent = Exam::passPercent();
        $passRatio = $passPercent / 100;
        $passedCount = count(array_filter(
            $recordedResults,
            function (array $row) use ($passRatio): bool {
                $total = (float) $row['total_score'];

                return $total > 0 && (float) $row['score'] >= $total * $passRatio;
            },
        ));

        $stats = [
            'total_students' => $expectedStudents,
            'recorded_students' => $resultCount,
            'average_score' => $resultCount > 0 ? round((float) collect($recordedResults)->avg('score'), 2) : null,
            'max_score' => $resultCount > 0 ? round((float) collect($recordedResults)->max('score'), 2) : null,
            'min_score' => $resultCount > 0 ? round((float) collect($recordedResults)->min('score'), 2) : null,
            'pass_rate' => $expectedStudents > 0
                ? round(($passedCount / $expectedStudents) * 100, 2)
                : 0.0,
            'pass_percent' => $passPercent,
        ];

        // 按得分率分段（互斥）：97+ / 95–97 / 90–95 / 80–90 / <80
        $distribution = [
            'ge_97' => count(array_filter($recordedResults, fn (array $row): bool => $row['percentage'] >= 97)),
            'ge_95' => count(array_filter($recordedResults, fn (array $row): bool => $row['percentage'] >= 95 && $row['percentage'] < 97)),
            'ge_90' => count(array_filter($recordedResults, fn (array $row): bool => $row['percentage'] >= 90 && $row['percentage'] < 95)),
            'ge_80' => count(array_filter($recordedResults, fn (array $row): bool => $row['percentage'] >= 80 && $row['percentage'] < 90)),
            'below_80' => count(array_filter($recordedResults, fn (array $row): bool => $row['percentage'] < 80)),
        ];

        return [
            'exam' => $this->examPayload($exam),
            'essayTopics' => $essayTopics,
            'skillItems' => $skillItems,
            'results' => $results,
            'stats' => $stats,
            'distribution' => $distribution,
        ];
    }

    /**
     * 成绩录入页载荷（双轨：培训班 course_class_id / 校区 school+grade）。
     *
     * @return array<string, mixed>
     */
    public function getResultCreateData(Exam $exam, Request $request): array
    {
        /** @var Collection<int, CourseClass> $trainingClasses */
        $trainingClasses = CourseClass::query()
            ->with(['course:id,name'])
            ->where('status', ClassStatus::Active->value)
            ->orderBy('name')
            ->get(['id', 'name', 'course_id']);

        $schools = School::query()->orderBy('name')->get(['id', 'name']);
        /** @var array<int, string> $schoolNames */
        $schoolNames = $schools
            ->mapWithKeys(fn (School $school): array => [$school->id => $school->name])
            ->all();

        /** @var Collection<int, object{school_id: int, grade: string, student_count: int}> $schoolClassRows */
        $schoolClassRows = Student::query()
            ->whereIn('id', $this->activeStudentsQuery())
            ->whereNotNull('school_id')
            ->whereNotNull('grade')
            ->select('school_id', 'grade', DB::raw('COUNT(*) as student_count'))
            ->groupBy('school_id', 'grade')
            ->get();

        $schoolClasses = $schoolClassRows
            ->map(function (object $row) use ($schoolNames): array {
                // 学校软删后学员行兜底为空名
                $schoolName = $schoolNames[(int) $row->school_id] ?? '';

                return [
                    'school_id' => (int) $row->school_id,
                    'school_name' => $schoolName,
                    'grade' => $row->grade,
                    'label' => $schoolName.' - '.$row->grade,
                    'student_count' => (int) $row->student_count,
                ];
            })
            ->sortBy('label')
            ->pipe(fn ($rows): array => array_values($rows->all()));

        $students = [];
        $className = '';
        $selectedEssayTopic = null;
        $selectedType = (string) $request->input('type', 'training');
        $selectedClassId = $request->input('class_id');
        $selectedGrade = $request->input('grade');
        $selectedSchoolId = $request->input('school_id');

        if ($selectedType === 'training' && $selectedClassId) {
            $result = $this->getTrainingClassStudents($exam, (int) $selectedClassId);
            $students = $result['students'];
            $className = $result['class_name'];
        } elseif ($selectedType === 'school' && $selectedSchoolId && $selectedGrade) {
            $result = $this->getSchoolClassStudents($exam, (int) $selectedSchoolId, (string) $selectedGrade);
            $students = $result['students'];
            $className = $result['class_name'];
            $selectedEssayTopic = $result['essay_topic'];
        }

        return [
            'exam' => $this->examPayload($exam),
            'trainingClasses' => $trainingClasses
                ->map(fn (CourseClass $class): array => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'course_name' => $class->course?->name,
                ])
                ->pipe(fn ($rows): array => array_values($rows->all())),
            'schools' => $schools
                ->map(fn (School $school): array => [
                    'id' => $school->id,
                    'name' => $school->name,
                ])
                ->pipe(fn ($rows): array => array_values($rows->all())),
            'schoolClasses' => $schoolClasses,
            'students' => $students,
            'className' => $className,
            'selectedEssayTopic' => $selectedEssayTopic,
            'filters' => [
                'type' => $selectedType,
                'class_id' => $selectedClassId,
                'grade' => $selectedGrade,
                'school_id' => $selectedSchoolId !== null ? (string) $selectedSchoolId : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function examPayload(Exam $exam): array
    {
        return [
            'id' => $exam->id,
            'name' => $exam->name,
            'display_name' => $exam->display_name,
            'half_year_label' => $exam->half_year_label,
            'exam_date' => $exam->exam_date->format('Y-m-d'),
            'exam_type' => $exam->exam_type->value,
            'exam_type_label' => $exam->exam_type_label,
        ];
    }

    /**
     * 培训班学员行（active 报名学员，全考已有成绩预填——每考每生一条不能按班过滤）。
     *
     * @return array{students: list<array<string, mixed>>, class_name: string}
     */
    protected function getTrainingClassStudents(Exam $exam, int $classId): array
    {
        $class = CourseClass::query()->find($classId);

        if ($class === null) {
            return ['students' => [], 'class_name' => ''];
        }

        /** @var Collection<int, Student> $students */
        $students = Student::query()
            ->whereIn('id', $this->activeStudentsQuery())
            ->whereIn('students.id', function ($query) use ($classId): void {
                $query->select('student_id')
                    ->from('enrollments')
                    ->where('course_class_id', $classId)
                    ->where('status', EnrollmentStatus::Active->value);
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'students' => $this->rosterRowsWithExisting($exam, $students),
            'class_name' => $class->name,
        ];
    }

    /**
     * 校区学员行（school + grade 在读学员 + 匹配作文题）。
     *
     * @return array{students: list<array<string, mixed>>, class_name: string, essay_topic: ?string}
     */
    protected function getSchoolClassStudents(Exam $exam, int $schoolId, string $grade): array
    {
        $schoolName = (string) School::query()->whereKey($schoolId)->value('name');

        /** @var Collection<int, Student> $students */
        $students = Student::query()
            ->whereIn('id', $this->activeStudentsQuery())
            ->where('school_id', $schoolId)
            ->where('grade', $grade)
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'students' => $this->rosterRowsWithExisting($exam, $students),
            'class_name' => $schoolName.' - '.$grade,
            'essay_topic' => $exam->essayTopics()
                ->where('school_id', $schoolId)
                ->where('grade', $grade)
                ->value('topic'),
        ];
    }

    /**
     * @param  Collection<int, Student>  $students
     * @return list<array<string, mixed>>
     */
    protected function rosterRowsWithExisting(Exam $exam, Collection $students): array
    {
        $existingResults = $exam->examResults()->get()->keyBy('student_id');

        return $students
            ->map(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'existing_score' => $existingResults->get($student->id)?->score,
                'existing_total_score' => $existingResults->get($student->id)?->total_score,
                'existing_remark' => $existingResults->get($student->id)?->remark,
            ])
            ->pipe(fn ($rows): array => array_values($rows->all()));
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
