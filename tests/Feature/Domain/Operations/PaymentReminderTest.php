<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus as EnrollmentPaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Models\PaymentReminder;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();

    $this->course = Course::create([
        'name' => '催费课程',
        'lesson_price' => 100,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);
    $this->class = CourseClass::create([
        'course_id' => $this->course->id,
        'name' => '催费班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);
    $this->student = Student::create([
        'name' => '催费学员',
        'parent_name' => '家长',
        'parent_phone' => '13100003333',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    // 欠费报名：overdue + 负课次余额（进欠费名单）
    Enrollment::create([
        'course_class_id' => $this->class->id,
        'course_id' => $this->course->id,
        'student_id' => $this->student->id,
        'status' => EnrollmentStatus::Active,
        'payment_status' => EnrollmentPaymentStatus::Overdue,
        'due_date' => today()->subDay()->toDateString(),
        'enrolled_at' => today()->subDays(10),
    ]);
    DB::table('student_course_credits')->insert([
        'student_id' => $this->student->id,
        'course_id' => $this->course->id,
        'lesson_credit' => -2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

/**
 * 催费提醒（老仓 PaymentReminderTest 移植，站内信口径——无邮件断言）。
 */
test('记录催缴留痕并展示复制文案', function () {
    actingAs($this->admin)
        ->post('/admin/billing/reminders/remind', [
            'student_id' => $this->student->id,
            'course_class_id' => $this->class->id,
            'note' => '微信已催',
        ])
        ->assertRedirect();

    expect(PaymentReminder::query()->where([
        'student_id' => $this->student->id,
        'course_class_id' => $this->class->id,
        'action' => PaymentReminder::ACTION_REMIND,
        'channel' => PaymentReminder::CHANNEL_CLIPBOARD,
    ])->exists())->toBeTrue();

    // 催缴文案接口返回含金额与班级名
    actingAs($this->admin)
        ->get("/admin/billing/reminders/clipboard?student_id={$this->student->id}&course_class_id={$this->class->id}")
        ->assertOk()
        ->assertJsonStructure(['text']);

    $text = actingAs($this->admin)
        ->getJson("/admin/billing/reminders/clipboard?student_id={$this->student->id}&course_class_id={$this->class->id}")
        ->json('text');

    expect($text)->toContain('催费班级')
        ->and($text)->toContain('家长');
});

test('展期改报名 due_date 并留承诺日', function () {
    $promised = today()->addDays(7)->toDateString();

    actingAs($this->admin)
        ->post('/admin/billing/reminders/extend', [
            'student_id' => $this->student->id,
            'course_class_id' => $this->class->id,
            'promised_due_date' => $promised,
            'note' => '家长说下周付',
        ])
        ->assertRedirect();

    expect((string) Enrollment::query()
        ->where('course_class_id', $this->class->id)
        ->where('student_id', $this->student->id)
        ->value('due_date'))->toBe($promised.' 00:00:00');

    $reminder = PaymentReminder::query()
        ->where('action', PaymentReminder::ACTION_EXTEND)
        ->first();

    expect($reminder)->not->toBeNull()
        ->and($reminder->promised_due_date?->toDateString())->toBe($promised)
        ->and($reminder->note)->toBe('家长说下周付');
});

test('欠费名单展示催缴摘要', function () {
    PaymentReminder::create([
        'student_id' => $this->student->id,
        'course_class_id' => $this->class->id,
        'action' => PaymentReminder::ACTION_REMIND,
        'channel' => PaymentReminder::CHANNEL_CLIPBOARD,
        'sent_by' => $this->admin->id,
        'sent_at' => now()->subHour(),
    ]);

    actingAs($this->admin)
        ->get('/admin/billing/overdue')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('billing/Overdue/Index')
                ->where('overdue.0.student_id', $this->student->id)
                ->where('overdue.0.reminder_count', 1),
        );
});

test('非在读报名不能催缴', function () {
    actingAs($this->admin)
        ->post('/admin/billing/reminders/remind', [
            'student_id' => $this->student->id,
            'course_class_id' => 99999,
        ])
        ->assertSessionHasErrors('course_class_id');

    $otherStudent = Student::create([
        'name' => '未报名学员',
        'parent_name' => '家长',
        'parent_phone' => '13100004444',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    actingAs($this->admin)
        ->post('/admin/billing/reminders/remind', [
            'student_id' => $otherStudent->id,
            'course_class_id' => $this->class->id,
        ])
        ->assertSessionHasErrors('student_id');
});
