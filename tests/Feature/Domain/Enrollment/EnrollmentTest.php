<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Query\StudentTagResolver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->staff = User::factory()->role(UserRole::Staff)->create();
    $this->teacherUser = User::factory()->role(UserRole::Teacher)->create();

    $this->course = Course::create([
        'name' => '围棋启蒙',
        'is_enrollable' => true,
    ]);

    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'name' => '周六上午班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 2,
        'class_dates' => ['2027-01-02'],
        'status' => 'active',
    ]);

    $this->student = Student::create([
        'name' => '测试学员',
        'grade' => '一年级',
        'parent_name' => '测试家长',
        'parent_phone' => '13100001111',
    ]);
});

function enrollPayload(array $overrides = []): array
{
    return array_merge([
        'student_id' => 0, // 调用前覆盖
        'intent' => 'enroll',
    ], $overrides);
}

test('报名成功：默认待缴费 + 报名日', function () {
    actingAs($this->staff)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertRedirect();

    $enrollment = Enrollment::query()
        ->where('course_class_id', $this->class->id)
        ->where('student_id', $this->student->id)
        ->first();

    expect($enrollment)->not->toBeNull()
        ->and($enrollment->status)->toBe(EnrollmentStatus::Active)
        ->and($enrollment->payment_status)->toBe(PaymentStatus::PendingPayment)
        ->and($enrollment->enrolled_at)->not->toBeNull()
        ->and($enrollment->course_id)->toBe($this->course->id);
});

test('试听登记：trial 状态 + 试听日与来源必填', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
            'intent' => 'trial',
        ]))
        ->assertSessionHasErrors('trial_source');

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
            'intent' => 'trial',
            'trial_source' => '家长转介绍',
        ]))
        ->assertRedirect();

    $enrollment = Enrollment::query()->first();

    expect($enrollment->payment_status)->toBe(PaymentStatus::Trial)
        ->and($enrollment->trial_at)->not->toBeNull()
        // 老仓口径：trial 也落 enrolled_at（计费锚点——报名前的课不收费，
        // 试听缺省会把全班历史课次算进应收）
        ->and($enrollment->enrolled_at)->not->toBeNull()
        ->and($enrollment->trial_source)->toBe('家长转介绍');
});

test('学员×课程唯一 active 守卫（拍板 #1）：同课程另一班级再报名被拒', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertRedirect();

    $sameCourseClass = CourseClass::create([
        'course_id' => $this->course->id,
        'name' => '周日下午班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-03'],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->post("/admin/classes/{$sameCourseClass->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertSessionHasErrors('student_id');

    expect(Enrollment::query()->count())->toBe(1);
});

test('同班重复报名被拒；退班后同班重新报名复活原行', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertRedirect();

    // 重复报名（active）被拒
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertSessionHasErrors('student_id');

    // 退班
    $enrollment = Enrollment::query()->first();
    actingAs($this->admin)
        ->delete("/admin/enrollments/{$enrollment->id}", ['drop_reason' => '课程不合适'])
        ->assertRedirect();

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Dropped)
        ->and($enrollment->fresh()->dropped_at)->not->toBeNull()
        ->and($enrollment->fresh()->drop_reason)->toBe('课程不合适');

    // 同班重新报名：复活原行（库里仍只有一条记录）
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
        ]))
        ->assertRedirect();

    expect(Enrollment::query()->count())->toBe(1)
        ->and($enrollment->fresh()->status)->toBe(EnrollmentStatus::Active)
        ->and($enrollment->fresh()->dropped_at)->toBeNull();
});

test('容量守卫：满员拒收', function () {
    $other = Student::create(['name' => '学员乙', 'parent_phone' => '13100002222']);
    $third = Student::create(['name' => '学员丙', 'parent_phone' => '13100003333']);

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $other->id]))->assertRedirect();

    // max_students = 2 已满
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $third->id]))
        ->assertSessionHasErrors('course_class_id');
});

test('确认报名：试听转待缴费 + 确认日', function () {
    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload([
            'student_id' => $this->student->id,
            'intent' => 'trial',
            'trial_source' => '地推',
        ]))
        ->assertRedirect();

    $enrollment = Enrollment::query()->first();

    actingAs($this->admin)
        ->patch("/admin/enrollments/{$enrollment->id}/confirm", [])
        ->assertRedirect();

    $enrollment = $enrollment->fresh();

    expect($enrollment->payment_status)->toBe(PaymentStatus::PendingPayment)
        ->and($enrollment->confirmed_at)->not->toBeNull();
});

test('转班：from 行留痕 + to 行 upsert + 转班记录', function () {
    $otherStudent = Student::create(['name' => '学员乙', 'parent_phone' => '13100002222']);
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $otherStudent->id]))->assertRedirect();

    $targetCourse = Course::create(['name' => '围棋进阶', 'is_enrollable' => true]);
    $targetClass = CourseClass::create([
        'course_id' => $targetCourse->id,
        'name' => '进阶A班',
        'start_time' => '16:00',
        'end_time' => '17:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-09'],
        'status' => 'active',
    ]);

    actingAs($this->admin)
        ->post('/admin/enrollments/transfer', [
            'student_id' => $this->student->id,
            'from_class_id' => $this->class->id,
            'to_class_id' => $targetClass->id,
            'effective_on' => '2027-01-05',
            'note' => '水平提升',
        ])
        ->assertRedirect();

    $from = Enrollment::query()->where('course_class_id', $this->class->id)
        ->where('student_id', $this->student->id)->first();
    $to = Enrollment::query()->where('course_class_id', $targetClass->id)
        ->where('student_id', $this->student->id)->first();

    expect($from->status)->toBe(EnrollmentStatus::Dropped)
        ->and($from->dropped_at)->not->toBeNull()
        ->and($to)->not->toBeNull()
        ->and($to->status)->toBe(EnrollmentStatus::Active)
        ->and($to->course_id)->toBe($targetCourse->id)
        ->and(DB::table('class_transfers')->count())->toBe(1);
});

test('转班守卫：跨课程时目标课程已有在读报名被拒', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();

    $targetCourse = Course::create(['name' => '书法课', 'is_enrollable' => true]);
    $targetClass = CourseClass::create([
        'course_id' => $targetCourse->id,
        'name' => '书法A班',
        'start_time' => '16:00',
        'end_time' => '17:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-09'],
        'status' => 'active',
    ]);

    // 学员已在书法课另一班级在读（人为构造：直接入库同课程第二班）
    $targetClass2 = CourseClass::create([
        'course_id' => $targetCourse->id,
        'name' => '书法B班',
        'start_time' => '18:00',
        'end_time' => '19:30',
        'max_students' => 10,
        'class_dates' => ['2027-01-09'],
        'status' => 'active',
    ]);
    actingAs($this->admin)->post("/admin/classes/{$targetClass2->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();

    // 从周六班转入书法A班：书法课已有在读（书法B班）→ 拒
    actingAs($this->admin)
        ->post('/admin/enrollments/transfer', [
            'student_id' => $this->student->id,
            'from_class_id' => $this->class->id,
            'to_class_id' => $targetClass->id,
            'effective_on' => '2027-01-05',
        ])
        ->assertSessionHasErrors('student_id');
});

test('停课/结课班级拒收报名', function () {
    $this->class->update(['status' => 'finished']);

    actingAs($this->admin)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))
        ->assertSessionHasErrors('course_class_id');
});

test('有报名的班级拒删（Scheduling 删除保护接线）', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();

    actingAs($this->admin)
        ->delete("/admin/classes/{$this->class->id}")
        ->assertSessionHasErrors('class');

    expect(CourseClass::query()->count())->toBe(1);
});

test('四标签接线（Phase 1 遗留销项）：报名后学员标签变在读', function () {
    $resolver = app(StudentTagResolver::class);

    expect($resolver->resolve($this->student))
        ->toBe(StudentTag::NoEnrollment);

    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();

    expect($resolver->resolve($this->student))
        ->toBe(StudentTag::Enrolled);

    // 退班后：有历史但无 active → 已结课未离校
    $enrollment = Enrollment::query()->first();
    actingAs($this->admin)->delete("/admin/enrollments/{$enrollment->id}")->assertRedirect();

    expect($resolver->resolve($this->student))
        ->toBe(StudentTag::FinishedNotLeft);

    // 批量推导与单推导一致
    $tags = $resolver->resolveMany([$this->student]);
    expect($tags[$this->student->id])
        ->toBe(StudentTag::FinishedNotLeft);
});

test('班级名单页：teacher 看本班脱敏手机号，admin 全量', function () {
    actingAs($this->admin)->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))->assertRedirect();

    $adminPage = actingAs($this->admin)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    $roster = $adminPage['props']['roster'];
    expect($roster[0]['parentPhone'])->toBe('13100001111');

    // teacher 无任教班级 → 403
    actingAs($this->teacherUser)
        ->get("/admin/classes/{$this->class->id}")
        ->assertForbidden();

    // teacher 任教本班 → 打码
    $teacher = Teacher::create(['name' => '张老师', 'status' => 'active']);
    $this->class->update(['teacher_id' => $teacher->id]);
    $teacherUser = User::where('id', $this->teacherUser->id)->first();
    Teacher::where('id', $teacher->id)->update(['user_id' => $teacherUser->id]);

    $teacherPage = actingAs($teacherUser)
        ->get("/admin/classes/{$this->class->id}")
        ->assertOk()
        ->inertiaPage();

    expect($teacherPage['props']['roster'][0]['parentPhone'])->toBe('131****1111');
});

test('教师不能报名/退班/转班（写操作 admin/staff）', function () {
    actingAs($this->teacherUser)
        ->post("/admin/classes/{$this->class->id}/enrollments", enrollPayload(['student_id' => $this->student->id]))
        ->assertForbidden();

    actingAs($this->teacherUser)
        ->post('/admin/enrollments/transfer', [
            'student_id' => $this->student->id,
            'from_class_id' => $this->class->id,
            'to_class_id' => $this->class->id,
            'effective_on' => '2027-01-05',
        ])
        ->assertForbidden();
});
