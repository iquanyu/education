<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\School;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 在读学员（新仓无 students.status：「在读」= 存在 active 报名）。
 */
function examActiveStudent(School $school, string $grade, string $phone = '1310000'): Student
{
    $course = Course::create([
        'name' => '考试测试课程',
        'lesson_price' => 100,
        'total_lessons' => 4,
        'total_price' => '400',
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '考试测试班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 20,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);

    $student = Student::create([
        'name' => '学员'.$phone,
        'school_id' => $school->id,
        'grade' => $grade,
        'parent_name' => '家长',
        'parent_phone' => $phone.'0000',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-09-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $student;
}

test('admin can create exam with essay topics per school and grade', function () {
    $schoolA = School::create(['name' => '一中', 'type' => 'primary']);
    $schoolB = School::create(['name' => '二中', 'type' => 'primary']);

    $response = actingAs($this->admin)
        ->post(route('admin.exams.store'), [
            'name' => '2026秋期中',
            'exam_date' => '2026-10-20',
            'exam_type' => ExamType::Midterm->value,
            'essay_topics' => [
                [
                    'school_id' => $schoolA->id,
                    'grade' => '三年级',
                    'topic' => '我的家乡',
                ],
                [
                    'school_id' => $schoolB->id,
                    'grade' => '三年级',
                    'topic' => '秋天的校园',
                ],
            ],
        ])
        ->assertSessionHas('toast');

    // 切片 2 建成详情页后改跳 admin.exams.show（老仓断言口径）
    $exam = Exam::query()->where('name', '2026秋期中')->firstOrFail();

    $response->assertRedirect(route('admin.exams.index'));

    expect($exam->exam_type)->toBe(ExamType::Midterm)
        ->and($exam->essayTopics)->toHaveCount(2);

    $this->assertDatabaseHas('exam_essay_topics', [
        'exam_id' => $exam->id,
        'school_id' => $schoolA->id,
        'grade' => '三年级',
        'topic' => '我的家乡',
    ]);

    $log = OperationLog::query()
        ->where('module', OperationLog::MODULE_EXAM)
        ->where('action', OperationLog::ACTION_CREATE)
        ->where('model_id', $exam->id)
        ->latest('id')
        ->firstOrFail();

    expect($log->new_values['essay_topics'] ?? null)->toHaveCount(2)
        ->and($log->new_values['essay_topics'][0]['topic'] ?? null)->toBe('我的家乡');
});

test('creating exam rejects duplicate school and grade topics', function () {
    $school = School::create(['name' => '三中', 'type' => 'primary']);

    actingAs($this->admin)
        ->post(route('admin.exams.store'), [
            'name' => '重复题目考试',
            'exam_date' => '2026-10-21',
            'exam_type' => ExamType::Monthly->value,
            'essay_topics' => [
                [
                    'school_id' => $school->id,
                    'grade' => '四年级',
                    'topic' => '题目甲',
                ],
                [
                    'school_id' => $school->id,
                    'grade' => '四年级',
                    'topic' => '题目乙',
                ],
            ],
        ])
        ->assertSessionHasErrors('essay_topics.1.grade');

    expect(Exam::query()->where('name', '重复题目考试')->exists())->toBeFalse();
});

test('exam index can filter by exam type', function () {
    Exam::create([
        'name' => '十月月考',
        'exam_date' => '2026-10-10',
        'exam_type' => ExamType::Monthly,
    ]);

    actingAs($this->admin)
        ->get(route('admin.exams.index', ['exam_type' => ExamType::Monthly->value]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Index')
            ->has('exams.data', 1)
            ->where('exams.data.0.exam_type', ExamType::Monthly->value)
            ->where('exams.data.0.is_term_default', false)
            ->where('filters.exam_type', ExamType::Monthly->value)
        );
});

test('admin can update exam essay topics by sync', function () {
    $school = School::create(['name' => '四中', 'type' => 'middle']);
    $exam = Exam::create([
        'name' => '期末考',
        'exam_date' => '2026-12-01',
        'exam_type' => ExamType::Final,
    ]);
    $exam->essayTopics()->create([
        'school_id' => $school->id,
        'grade' => '初一',
        'topic' => '旧题目',
    ]);

    // 切片 2 建成详情页后改跳 admin.exams.show（老仓断言口径）
    actingAs($this->admin)
        ->put(route('admin.exams.update', $exam), [
            'name' => '期末考改',
            'exam_date' => '2026-12-02',
            'exam_type' => ExamType::Final->value,
            'essay_topics' => [
                [
                    'school_id' => $school->id,
                    'grade' => '初一',
                    'topic' => '新题目',
                ],
                [
                    'school_id' => $school->id,
                    'grade' => '初二',
                    'topic' => '另一题',
                ],
            ],
        ])
        ->assertRedirect(route('admin.exams.index'));

    $exam->refresh();

    expect($exam->name)->toBe('期末考改')
        ->and($exam->essayTopics)->toHaveCount(2);

    $this->assertDatabaseHas('exam_essay_topics', [
        'exam_id' => $exam->id,
        'grade' => '初一',
        'topic' => '新题目',
    ]);
    $this->assertDatabaseMissing('exam_essay_topics', [
        'exam_id' => $exam->id,
        'topic' => '旧题目',
    ]);

    $log = OperationLog::query()
        ->where('module', OperationLog::MODULE_EXAM)
        ->where('action', OperationLog::ACTION_UPDATE)
        ->where('model_id', $exam->id)
        ->latest('id')
        ->firstOrFail();

    expect($log->old_values['essay_topics'] ?? null)->toHaveCount(1)
        ->and($log->old_values['essay_topics'][0]['topic'] ?? null)->toBe('旧题目')
        ->and($log->new_values['essay_topics'] ?? null)->toHaveCount(2)
        ->and(collect($log->new_values['essay_topics'])->pluck('topic')->all())->toContain('新题目', '另一题');
});

test('exam edit page renders with essay topics', function () {
    $school = School::create(['name' => '实验小学', 'type' => 'primary']);
    examActiveStudent($school, '二年级', '1310001');
    $exam = Exam::create([
        'name' => '可编辑考试',
        'exam_date' => '2026-11-01',
        'exam_type' => ExamType::Other,
    ]);
    $exam->essayTopics()->create([
        'school_id' => $school->id,
        'grade' => '二年级',
        'topic' => '春天来了',
    ]);

    actingAs($this->admin)
        ->get(route('admin.exams.edit', $exam))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Edit')
            ->where('exam.name', '可编辑考试')
            ->has('exam.essay_topics', 1)
            ->where('exam.essay_topics.0.topic', '春天来了')
            ->has('schools', 1)
            ->where('grades', ['二年级'])
            ->has('gradesBySchoolType')
            ->where('gradesBySchoolType.primary.0', '一年级')
            ->where('gradesBySchoolType.middle.0', '初一')
            ->has('examTypeOptions')
            ->where('schools.0.type', 'primary')
        );
});

test('exam create options hide grades and schools without active students', function () {
    $primary = School::create(['name' => '有生源小学', 'type' => 'primary']);
    School::create(['name' => '空壳初中', 'type' => 'middle']);
    examActiveStudent($primary, '五年级', '1310002');

    actingAs($this->admin)
        ->get(route('admin.exams.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Create')
            ->where('grades', ['五年级'])
            ->where('schools', function ($schools) use ($primary) {
                $collection = collect($schools);

                return $collection->count() === 1
                    && (int) $collection->first()['id'] === $primary->id;
            })
        );
});
