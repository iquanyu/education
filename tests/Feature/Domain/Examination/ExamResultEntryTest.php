<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\School;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Faculty\Models\Teacher;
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
 *
 * @return array{course: Course, class: CourseClass, student: Student}
 */
function resultEntryClass(string $phone): array
{
    $course = Course::create([
        'name' => '成绩测试课程',
        'lesson_price' => 100,
        'total_lessons' => 4,
        'total_price' => '400',
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '成绩测试班'.$phone,
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 20,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);
    $student = Student::create([
        'name' => '学员'.$phone,
        'parent_name' => '家长',
        'parent_phone' => $phone,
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

    return ['course' => $course, 'class' => $class, 'student' => $student];
}

test('exam show lists all active students including those without scores', function () {
    $exam = Exam::create([
        'name' => '在读花名册考试',
        'exam_date' => '2026-11-14',
        'exam_type' => ExamType::Midterm,
    ]);

    $high = resultEntryClass('1310001')['student'];
    $low = resultEntryClass('1310002')['student'];
    $pending = resultEntryClass('1310003')['student'];
    // 未成单学员（无 active 报名）不进花名册——新仓「结课学员」口径对应物
    Student::create(['name' => '未报名学员', 'parent_name' => '家长', 'parent_phone' => '13100090000']);

    ExamResult::create([
        'exam_id' => $exam->id,
        'student_id' => $low->id,
        'score' => 70,
        'total_score' => 100,
    ]);
    ExamResult::create([
        'exam_id' => $exam->id,
        'student_id' => $high->id,
        'score' => 91,
        'total_score' => 100,
    ]);

    actingAs($this->admin)
        ->get(route('admin.exams.show', $exam))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Show')
            ->where('stats.total_students', 3)
            ->where('stats.recorded_students', 2)
            ->has('results', 3)
            ->where('results.0.student.id', $high->id)
            ->where('results.1.student.id', $low->id)
            ->where('results.2.student.id', $pending->id)
            ->where('results.0.recorded', true)
            ->where('results.2.recorded', false)
            ->where('results.2.score', null)
            ->where('results', fn ($results) => collect($results)->contains('student.name', '未报名学员') === false)
        );
});

test('exam show pass rate counts all active students as denominator', function () {
    $exam = Exam::create([
        'name' => '及格率考试',
        'exam_date' => '2026-11-14',
        'exam_type' => ExamType::Monthly,
    ]);

    // 4 名在读学员，1 名达标（≥60%）→ pass_rate = 25.0
    $students = [
        resultEntryClass('1310101')['student'],
        resultEntryClass('1310102')['student'],
        resultEntryClass('1310103')['student'],
        resultEntryClass('1310104')['student'],
    ];

    ExamResult::create(['exam_id' => $exam->id, 'student_id' => $students[0]->id, 'score' => 75, 'total_score' => 100]);
    ExamResult::create(['exam_id' => $exam->id, 'student_id' => $students[1]->id, 'score' => 50, 'total_score' => 100]);
    ExamResult::create(['exam_id' => $exam->id, 'student_id' => $students[2]->id, 'score' => 59, 'total_score' => 100]);
    // 第 4 名未录入

    actingAs($this->admin)
        ->get(route('admin.exams.show', $exam))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.total_students', 4)
            ->where('stats.recorded_students', 3)
            // Inertia JSON 序列化后浮点 25.0 变 int 25（老仓同款闭包断言口径）
            ->where('stats.pass_rate', fn ($rate) => (float) $rate === 25.0)
        );
});

test('exam show pass rate honors configured pass percent', function () {
    config(['edu.exam_pass_percent' => 80]);

    $exam = Exam::create([
        'name' => '高及格线考试',
        'exam_date' => '2026-11-14',
        'exam_type' => ExamType::Monthly,
    ]);

    $a = resultEntryClass('1310201')['student'];
    $b = resultEntryClass('1310202')['student'];

    ExamResult::create(['exam_id' => $exam->id, 'student_id' => $a->id, 'score' => 85, 'total_score' => 100]);
    ExamResult::create(['exam_id' => $exam->id, 'student_id' => $b->id, 'score' => 75, 'total_score' => 100]);

    actingAs($this->admin)
        ->get(route('admin.exams.show', $exam))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.pass_rate', fn ($rate) => (float) $rate === 50.0)
            ->where('stats.pass_percent', 80)
        );
});

test('result trend compares against exam_date baseline not created_at', function () {
    $student = resultEntryClass('1310301')['student'];

    $earlier = Exam::create([
        'name' => '早期考试（exam_date 更早，created_at 更晚）',
        'exam_date' => '2026-09-01',
        'exam_type' => ExamType::Monthly,
    ]);
    ExamResult::create(['exam_id' => $earlier->id, 'student_id' => $student->id, 'score' => 90, 'total_score' => 100]);
    $earlier->forceFill(['created_at' => now()->addDays(5)])->saveQuietly();

    $later = Exam::create([
        'name' => '后期考试（exam_date 更晚，created_at 更早）',
        'exam_date' => '2026-10-01',
        'exam_type' => ExamType::Monthly,
    ]);
    ExamResult::create(['exam_id' => $later->id, 'student_id' => $student->id, 'score' => 80, 'total_score' => 100]);
    $later->forceFill(['created_at' => now()->subDays(5)])->saveQuietly();

    $current = Exam::create([
        'name' => '当前考试',
        'exam_date' => '2026-11-01',
        'exam_type' => ExamType::Monthly,
    ]);

    // 基线应为 exam_date 更晚的「后期考试」80 分 → 70 分 = down（若按 created_at 会拿 90 分 = down 同样成立，
    // 但若录入 85 分则区分：exam_date 基线 80 → up；created_at 基线 90 → down）
    actingAs($this->admin)
        ->post(route('admin.exams.results.store', $current), [
            'results' => [
                ['student_id' => $student->id, 'score' => 85, 'total_score' => 100],
            ],
        ])
        ->assertRedirect(route('admin.exams.show', $current));

    $this->assertDatabaseHas('exam_results', [
        'exam_id' => $current->id,
        'student_id' => $student->id,
        'trend' => 'up',
    ]);
});

test('switching training class reloads existing scores for that class only', function () {
    $exam = Exam::create([
        'name' => '班级切换成绩',
        'exam_date' => '2026-11-14',
        'exam_type' => ExamType::Midterm,
    ]);

    $classA = resultEntryClass('1310401');
    $classB = resultEntryClass('1310402');

    ExamResult::create([
        'exam_id' => $exam->id,
        'student_id' => $classA['student']->id,
        'course_class_id' => $classA['class']->id,
        'score' => 88,
        'total_score' => 100,
        'remark' => '甲班已录',
    ]);

    actingAs($this->admin)
        ->get(route('admin.exams.results.create', [
            'exam' => $exam,
            'type' => 'training',
            'class_id' => $classA['class']->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Results/Create')
            ->has('students', 1)
            ->where('students.0.id', $classA['student']->id)
            ->where('students.0.existing_remark', '甲班已录'));

    actingAs($this->admin)
        ->get(route('admin.exams.results.create', [
            'exam' => $exam,
            'type' => 'training',
            'class_id' => $classB['class']->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Results/Create')
            ->has('students', 1)
            ->where('students.0.id', $classB['student']->id)
            ->where('students.0.existing_score', null));

    $this->assertDatabaseHas('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $classA['student']->id,
        'course_class_id' => $classA['class']->id,
        'score' => 88,
    ]);
});

test('training class entry prefills scores saved without course_class_id', function () {
    $exam = Exam::create([
        'name' => '校区成绩回填',
        'exam_date' => '2026-11-14',
        'exam_type' => ExamType::Midterm,
    ]);

    $setup = resultEntryClass('1310501');

    ExamResult::create([
        'exam_id' => $exam->id,
        'student_id' => $setup['student']->id,
        'course_class_id' => null,
        'score' => 97,
        'total_score' => 100,
    ]);

    actingAs($this->admin)
        ->get(route('admin.exams.results.create', [
            'exam' => $exam,
            'type' => 'training',
            'class_id' => $setup['class']->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Results/Create')
            ->has('students', 1)
            ->where('students.0.id', $setup['student']->id)
            // score 列 decimal(5,2)：Eloquent 取回 '97.00' 字符串（老仓同款断言）
            ->where('students.0.existing_score', '97.00')
        );
});

test('result create lists all students for school and grade not class name', function () {
    $school = School::create(['name' => '实验一小', 'type' => 'primary']);
    $exam = Exam::create([
        'name' => '录入页考试',
        'exam_date' => '2026-10-01',
        'exam_type' => ExamType::Monthly,
    ]);
    $exam->essayTopics()->create([
        'school_id' => $school->id,
        'grade' => '五年级',
        'topic' => '我的书包',
    ]);

    $course = Course::create([
        'name' => '校区录入测试课程',
        'lesson_price' => 100,
        'total_lessons' => 4,
        'total_price' => '400',
        'is_enrollable' => true,
    ]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '校区录入测试班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 20,
        'class_dates' => ['2026-10-01'],
        'status' => 'active',
    ]);

    $fifthA = Student::create(['name' => '五年级甲', 'school_id' => $school->id, 'grade' => '五年级', 'class_name' => '1班', 'parent_name' => '家长', 'parent_phone' => '13106010001']);
    $fifthB = Student::create(['name' => '五年级乙', 'school_id' => $school->id, 'grade' => '五年级', 'class_name' => '2班', 'parent_name' => '家长', 'parent_phone' => '13106010002']);
    Student::create(['name' => '四年级丙', 'school_id' => $school->id, 'grade' => '四年级', 'class_name' => '1班', 'parent_name' => '家长', 'parent_phone' => '13106010003']);

    foreach ([$fifthA, $fifthB] as $student) {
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
    }

    actingAs($this->admin)
        ->get(route('admin.exams.results.create', [
            'exam' => $exam,
            'type' => 'school',
            'grade' => '五年级',
            'school_id' => $school->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Results/Create')
            ->where('selectedEssayTopic', '我的书包')
            ->where('className', '实验一小 - 五年级')
            ->where('filters.grade', '五年级')
            ->where('filters.school_id', (string) $school->id)
            ->has('students', 2)
            ->where('schoolClasses', function ($classes) {
                $fifth = collect($classes)->firstWhere('label', '实验一小 - 五年级');

                return $fifth !== null && (int) $fifth['student_count'] === 2;
            })
        );
});

test('admin can store partial exam results for filled students only', function () {
    $exam = Exam::create([
        'name' => '部分录入',
        'exam_date' => '2026-10-05',
        'exam_type' => ExamType::Monthly,
    ]);
    $filled = resultEntryClass('1310701')['student'];
    $skipped = resultEntryClass('1310702')['student'];

    actingAs($this->admin)
        ->post(route('admin.exams.results.store', $exam), [
            'results' => [
                [
                    'student_id' => $filled->id,
                    'score' => 92,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertRedirect(route('admin.exams.show', $exam))
        ->assertSessionHas('toast');

    $this->assertDatabaseHas('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $filled->id,
        'score' => 92,
    ]);
    $this->assertDatabaseMissing('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $skipped->id,
    ]);
});

test('storing exam results rejects score above total score', function () {
    $exam = Exam::create([
        'name' => '超额校验',
        'exam_date' => '2026-10-06',
        'exam_type' => ExamType::Monthly,
    ]);
    $student = resultEntryClass('1310801')['student'];

    actingAs($this->admin)
        ->post(route('admin.exams.results.store', $exam), [
            'results' => [
                [
                    'student_id' => $student->id,
                    'score' => 110,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertSessionHasErrors('results.0.score');

    $this->assertDatabaseMissing('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $student->id,
    ]);
});

test('admin can continue recording after storing exam results', function () {
    $exam = Exam::create([
        'name' => '连录考试',
        'exam_date' => '2026-10-07',
        'exam_type' => ExamType::Monthly,
    ]);
    $student = resultEntryClass('1310901')['student'];

    actingAs($this->admin)
        ->post(route('admin.exams.results.store', $exam), [
            'continue' => true,
            'results' => [
                [
                    'student_id' => $student->id,
                    'score' => 90,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertRedirect(route('admin.exams.results.create', $exam))
        ->assertSessionHas('toast');

    $this->assertDatabaseHas('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'score' => 90,
    ]);
});

test('teacher can store exam results for own class only', function () {
    // P1-3 越权修复：teacher 仅本班（老仓「teacher 可给任意学员录成绩」反转为越权拒绝）
    $teacherUser = User::factory()->role(UserRole::Teacher)->create();
    $ownClass = resultEntryClass('1311001');
    // User::teacher 为 HasOne（FK 在 teachers 表）：先建档案再 update user_id（RollCallTest 同款）
    $teacher = Teacher::create(['name' => '本班教师', 'status' => 'active']);
    Teacher::query()->whereKey($teacher->id)->update(['user_id' => $teacherUser->id]);
    $ownClass['class']->update(['teacher_id' => $teacher->id]);

    $exam = Exam::create([
        'name' => '教师录入考试',
        'exam_date' => '2026-10-08',
        'exam_type' => ExamType::Monthly,
    ]);

    // 本班：允许
    actingAs($teacherUser)
        ->post(route('admin.exams.results.store', $exam), [
            'course_class_id' => $ownClass['class']->id,
            'results' => [
                [
                    'student_id' => $ownClass['student']->id,
                    'score' => 88,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertRedirect(route('admin.exams.show', $exam));

    $this->assertDatabaseHas('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $ownClass['student']->id,
        'score' => 88,
    ]);

    // 他班：403
    $otherClass = resultEntryClass('1311102');
    actingAs($teacherUser)
        ->post(route('admin.exams.results.store', $exam), [
            'course_class_id' => $otherClass['class']->id,
            'results' => [
                [
                    'student_id' => $otherClass['student']->id,
                    'score' => 66,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('exam_results', [
        'exam_id' => $exam->id,
        'student_id' => $otherClass['student']->id,
    ]);

    // 校区按校+年级路径（无 course_class_id）：403
    actingAs($teacherUser)
        ->post(route('admin.exams.results.store', $exam), [
            'results' => [
                [
                    'student_id' => $otherClass['student']->id,
                    'score' => 77,
                    'total_score' => 100,
                ],
            ],
        ])
        ->assertForbidden();

    // 录入页他班 query 也拒绝
    actingAs($teacherUser)
        ->get(route('admin.exams.results.create', [
            'exam' => $exam,
            'type' => 'training',
            'class_id' => $otherClass['class']->id,
        ]))
        ->assertForbidden();
});

test('录成绩操作日志 model_type 为 morph class 字符串（MySQL 1406 回归防护）', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();
    $ctx = resultEntryClass('13900009999');
    $exam = Exam::create([
        'name' => '日志回归考',
        'exam_date' => '2026-12-31',
        'exam_type' => ExamType::Monthly,
    ]);

    $response = $this->actingAs($admin)
        ->post("/admin/exams/{$exam->id}/results", [
            'results' => [
                ['student_id' => $ctx['student']->id, 'score' => 90, 'total_score' => 100],
            ],
        ]);

    $response->assertRedirect();
    $log = DB::table('operation_logs')->where('module', 'exam')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and(mb_strlen($log->model_type))->toBeLessThanOrEqual(50)
        ->and($log->model_type)->toBe($exam->getMorphClass())
        ->and($log->model_id)->toBe($exam->id)
        ->and(DB::table('exam_results')->where('exam_id', $exam->id)->count())->toBe(1);
});
