<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Directory\Models\School;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Operations\Services\TodoService;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

test('exam ensure-defaults command creates one midterm and one final per term', function () {
    $this->travelTo(Carbon::parse('2026-10-15'));

    expect(Exam::query()->count())->toBe(0);

    $this->artisan('exams:ensure-defaults')
        ->assertSuccessful();

    actingAs($this->admin)
        ->get(route('admin.exams.index'))
        ->assertOk()
        ->assertSessionMissing('toast')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Index')
            ->has('exams.data', 4)
            ->has('examTypeOptions')
            ->where('exams.data.0.is_term_default', true)
        );

    $exams = Exam::query()->orderBy('exam_date')->get();

    expect($exams)->toHaveCount(4)
        ->and($exams->pluck('exam_type')->map->value->all())->toBe([
            ExamType::Midterm->value,
            ExamType::Final->value,
            ExamType::Midterm->value,
            ExamType::Final->value,
        ])
        ->and($exams->pluck('name')->all())->toBe([
            '2026-2027学年上学期期中',
            '2026-2027学年上学期期末',
            '2026-2027学年下学期期中',
            '2026-2027学年下学期期末',
        ]);

    $this->artisan('exams:ensure-defaults')
        ->assertSuccessful();

    expect(Exam::query()->count())->toBe(4);
});

test('january exam date is labeled first half year', function () {
    $exam = Exam::make([
        'name' => '2026-2027学年上学期期末',
        'exam_date' => Carbon::parse('2027-01-14'),
    ]);

    expect($exam->half_year_label)->toBe('上半年')
        ->and($exam->display_name)->toBe('2026-2027学年上学期期末（上半年）')
        ->and($exam->name)->toBe('2026-2027学年上学期期末');
});

test('july exam date is labeled second half year', function () {
    $exam = Exam::make([
        'name' => '月考',
        'exam_date' => Carbon::parse('2026-07-01'),
    ]);

    expect($exam->half_year_label)->toBe('下半年')
        ->and($exam->display_name)->toBe('月考（下半年）');
});

test('topic stats groups essay topics by grade for term and type', function () {
    $schoolA = School::create(['name' => '一中', 'type' => 'primary']);
    $schoolB = School::create(['name' => '二中', 'type' => 'primary']);

    $midtermA = Exam::create([
        'name' => '2025秋期中A',
        'exam_date' => '2025-11-10',
        'exam_type' => ExamType::Midterm,
    ]);
    $midtermB = Exam::create([
        'name' => '2025秋期中B',
        'exam_date' => '2025-11-20',
        'exam_type' => ExamType::Midterm,
    ]);
    // Another academic year, same term/type — should still count
    $midtermPriorYear = Exam::create([
        'name' => '2024秋期中',
        'exam_date' => '2024-11-12',
        'exam_type' => ExamType::Midterm,
    ]);
    $final = Exam::create([
        'name' => '2026春期末',
        'exam_date' => '2026-06-15',
        'exam_type' => ExamType::Final,
    ]);

    $sharedTopic = '那一刻，我长大了';

    $midtermA->essayTopics()->create(['school_id' => $schoolA->id, 'grade' => '五年级', 'topic' => $sharedTopic]);
    $midtermB->essayTopics()->create(['school_id' => $schoolB->id, 'grade' => '五年级', 'topic' => $sharedTopic]);
    $midtermPriorYear->essayTopics()->create(['school_id' => $schoolA->id, 'grade' => '五年级', 'topic' => $sharedTopic]);
    $midtermB->essayTopics()->create(['school_id' => $schoolA->id, 'grade' => '五年级', 'topic' => '我的梦想']);
    // Different grade — shown in its own grade block
    $midtermA->essayTopics()->create(['school_id' => $schoolA->id, 'grade' => '四年级', 'topic' => $sharedTopic]);
    // Different exam type / term — excluded
    $final->essayTopics()->create(['school_id' => $schoolA->id, 'grade' => '五年级', 'topic' => $sharedTopic]);

    actingAs($this->admin)
        ->get(route('admin.exams.topicStats', [
            'exam_type' => ExamType::Midterm->value,
            'term' => 'first',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/TopicStats')
            ->missing('filters.grade')
            ->missing('rows')
            ->where('filters.exam_type', 'midterm')
            ->where('filters.term', 'first')
            ->missing('filters.academic_year')
            ->where('term_label', '上学期')
            ->where('term_months', '每年 9 月—次年 1 月')
            ->where('totals.topic_rows', 5)
            ->where('totals.distinct_topics', 2)
            ->where('totals.exams', 3)
            ->where('totals.grades', 2)
            ->has('by_grade', 2)
            ->where('by_grade.0.grade', '四年级')
            ->where('by_grade.0.totals.topic_rows', 1)
            ->where('by_grade.0.rows.0.topic', $sharedTopic)
            ->where('by_grade.0.rows.0.occurrence_count', 1)
            ->where('by_grade.0.rows.0.percent', 100)
            ->where('by_grade.1.grade', '五年级')
            ->where('by_grade.1.totals.topic_rows', 4)
            ->where('by_grade.1.totals.distinct_topics', 2)
            ->where('by_grade.1.rows.0.topic', $sharedTopic)
            ->where('by_grade.1.rows.0.occurrence_count', 3)
            ->where('by_grade.1.rows.0.exam_count', 3)
            ->where('by_grade.1.rows.0.school_count', 2)
            ->where('by_grade.1.rows.0.percent', 75)
            ->where('by_grade.1.rows.0.exams.0.name', fn ($name) => is_string($name) && $name !== '')
            ->where('by_grade.1.rows.1.topic', '我的梦想')
            ->where('by_grade.1.rows.1.occurrence_count', 1)
        );
});

test('todo center includes recent exams without results', function () {
    $this->travelTo(Carbon::parse('2026-11-20'));

    $unrecorded = Exam::create([
        'name' => '待录考试',
        'exam_date' => '2026-11-10',
        'exam_type' => ExamType::Monthly,
    ]);
    Exam::create([
        'name' => '已录考试',
        'exam_date' => '2026-11-15',
        'exam_type' => ExamType::Monthly,
    ]);
    // 超过回看窗口（默认 45 天）的 0 成绩考试不进待办
    Exam::create([
        'name' => '远期考试',
        'exam_date' => '2026-08-01',
        'exam_type' => ExamType::Monthly,
    ]);

    $student = Student::create(['name' => '学员甲', 'parent_name' => '家长', 'parent_phone' => '13100000001']);
    ExamResult::create([
        'exam_id' => 2,
        'student_id' => $student->id,
        'score' => 90,
        'total_score' => 100,
    ]);

    $payload = app(TodoService::class)->buildCenter($this->admin);

    $examTodos = collect($payload['todos'])->where('type', 'exam');

    expect($examTodos->pluck('id')->all())->toBe(['exam-'.$unrecorded->id])
        ->and($examTodos->first()['title'])->toBe('待录考试 - 成绩未录入')
        ->and($examTodos->first()['href'])->toBe('/admin/exams/'.$unrecorded->id)
        ->and($payload['summary']['exam'])->toBe(1);
});

test('student show page renders profile enrollments and exam results', function () {
    $school = School::create(['name' => '实验小学', 'type' => 'primary']);
    $student = Student::create([
        'name' => '成绩学员',
        'gender' => 'male',
        'school_id' => $school->id,
        'grade' => '五年级',
        'parent_name' => '家长',
        'parent_phone' => '13100000002',
    ]);

    $examA = Exam::create(['name' => '十月月考', 'exam_date' => '2026-10-10', 'exam_type' => ExamType::Monthly]);
    $examB = Exam::create(['name' => '期中考', 'exam_date' => '2026-11-10', 'exam_type' => ExamType::Midterm]);

    ExamResult::create(['exam_id' => $examA->id, 'student_id' => $student->id, 'score' => 85, 'total_score' => 100, 'trend' => 'stable']);
    ExamResult::create(['exam_id' => $examB->id, 'student_id' => $student->id, 'score' => 92, 'total_score' => 100, 'trend' => 'up']);

    actingAs($this->admin)
        ->get(route('admin.students.show', $student))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('student/Show')
            ->where('student.name', '成绩学员')
            ->where('student.school_name', '实验小学')
            ->has('examResults', 2)
            ->where('examResults.0.exam_id', $examA->id)
            ->where('examResults.1.exam_id', $examB->id)
            ->where('examResults.1.trend', 'up')
        );

    // JSON 端点（学员页成绩 tab 懒加载）
    actingAs($this->admin)
        ->get(route('admin.students.exam-results', $student))
        ->assertOk()
        ->assertJsonCount(2);
});
