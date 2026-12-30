<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Billing\Data\LedgerType;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Query\OverdueQuery;
use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 修复扣次基座（老仓 RepairAttendanceLessonCreditsTest 移植）：20 节 × ¥50，出勤无流水。
 *
 * @return array{student: Student, class: CourseClass, record: AttendanceRecord}
 */
function repairAttendanceSetup(int $lessonCredit = 0): array
{
    $student = Student::create([
        'name' => '修复扣次学员',
        'parent_name' => '家长',
        'parent_phone' => '13100007777',
    ]);

    $course = Course::create([
        'name' => '修复扣次课程',
        'lesson_price' => 50,
        'total_lessons' => 20,
        'is_enrollable' => true,
    ]);

    $classDates = [];
    $cursor = Carbon::parse('2026-09-01');
    while (count($classDates) < 20) {
        $classDates[] = $cursor->toDateString();
        $cursor->addDay();
    }

    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '修复扣次班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 30,
        'class_dates' => $classDates,
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $class->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'pending_payment',
        'enrolled_at' => '2026-09-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($lessonCredit !== 0) {
        DB::table('student_course_credits')->insert([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'lesson_credit' => $lessonCredit,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $record = AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => '2026-09-10',
        'status' => AttendanceStatus::Present,
    ]);

    return compact('student', 'class', 'record');
}

test('roll call present deducts credit via sync hook', function () {
    // Phase 3 预留点收口验收：点名保存 → AttendanceCreditSync 扣次
    $this->travelTo('2026-09-11');
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(2);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $class->id,
            'class_date' => '2026-09-10',
            'attendances' => [
                $student->id => ['status' => 'present'],
            ],
        ])->assertRedirect();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(1)
        ->and(StudentCreditLedger::query()->where('student_id', $student->id)
            ->where('type', LedgerType::Consume->value)
            ->where('lessons_delta', -1)->exists())->toBeTrue();
    // 余额负 → 报名置 overdue
});

test('roll call present without credit marks negative balance overdue', function () {
    $this->travelTo('2026-09-11');
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(0);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $class->id,
            'class_date' => '2026-09-10',
            'attendances' => [
                $student->id => ['status' => 'present'],
            ],
        ])->assertRedirect();

    $credits = app(CreditLedgerService::class);

    expect($credits->balanceFor($student->id, (int) $class->course_id))->toBe(-1)
        ->and(Enrollment::query()->where('student_id', $student->id)
            ->where('course_class_id', $class->id)->value('payment_status'))->toBe(PaymentStatus::Overdue);
});

test('present then leave reverses with adjust ledger', function () {
    $this->travelTo('2026-09-11');
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(5);

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $class->id,
            'class_date' => '2026-09-10',
            'attendances' => [
                $student->id => ['status' => 'present'],
            ],
        ])->assertRedirect();

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $class->id,
            'class_date' => '2026-09-10',
            'attendances' => [
                $student->id => ['status' => 'leave'],
            ],
        ])->assertRedirect();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(5)
        ->and(StudentCreditLedger::query()->where('student_id', $student->id)
            ->where('type', LedgerType::Adjust->value)
            ->where('lessons_delta', 1)->exists())->toBeTrue();
});

test('leave then present again re-consumes without double ledger', function () {
    // leave → present → leave：净额保持 0 条消耗
    $this->travelTo('2026-09-11');
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(2);

    foreach ([['leave'], ['present'], ['leave']] as [$status]) {
        actingAs($this->admin)
            ->post('/admin/attendance/roll-call', [
                'course_class_id' => $class->id,
                'class_date' => '2026-09-10',
                'attendances' => [
                    $student->id => ['status' => $status],
                ],
            ])->assertRedirect();
    }

    $credits = app(CreditLedgerService::class);
    $ledgers = StudentCreditLedger::query()->where('student_id', $student->id)->get();
    $net = (int) $ledgers->sum('lessons_delta');

    // 起始 present → leave → present → leave：净变动 0，余额回到 2，
    // consume 与冲正成对出现（unique attendance_id+type 不变保持）
    expect($credits->balanceFor($student->id, (int) $class->course_id))->toBe(2)
        ->and($net)->toBe(0)
        ->and($ledgers->where('type', LedgerType::Consume->value)->count())->toBe(1)
        ->and($ledgers->where('type', LedgerType::Adjust->value)->count())->toBe(1)
        ->and(Enrollment::query()->where('student_id', $student->id)
            ->where('course_class_id', $class->id)->value('payment_status'))->toBe(PaymentStatus::PendingPayment);
});

/**
 * 老仓 MakeupCreditDeductionTest 基座：原班/补入班同日同课程。
 *
 * @return array{student: Student, original: CourseClass, target: CourseClass}
 */
function makeupCreditSetup(): array
{
    $student = Student::create([
        'name' => '补课扣次学员',
        'parent_name' => '家长',
        'parent_phone' => '13100008888',
    ]);

    $course = Course::create([
        'name' => '补课扣次课程',
        'lesson_price' => 50,
        'total_lessons' => 10,
        'is_enrollable' => true,
    ]);

    $original = CourseClass::create([
        'course_id' => $course->id,
        'name' => '原班',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 20,
        'class_dates' => ['2026-09-05'],
        'status' => 'active',
    ]);

    $target = CourseClass::create([
        'course_id' => $course->id,
        'name' => '补入班',
        'start_time' => '14:00',
        'end_time' => '15:30',
        'max_students' => 20,
        'class_dates' => ['2026-09-05'],
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        'course_class_id' => $original->id,
        'course_id' => $course->id,
        'student_id' => $student->id,
        'status' => 'active',
        'payment_status' => 'paid',
        'enrolled_at' => '2026-09-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('student_course_credits')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'lesson_credit' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return compact('student', 'original', 'target');
}

test('present then makeup deducts credit only once on target class', function () {
    // 老仓 MakeupCreditDeductionTest 移植：present 扣 → 安排补课冲正 → 完成补课在补入班再扣
    ['student' => $student, 'original' => $original, 'target' => $target] = makeupCreditSetup();

    $this->travelTo('2026-09-06');

    actingAs($this->admin)
        ->post('/admin/attendance/roll-call', [
            'course_class_id' => $original->id,
            'class_date' => '2026-09-05',
            'attendances' => [
                $student->id => ['status' => 'present'],
            ],
        ])->assertRedirect();

    $credits = app(CreditLedgerService::class);
    expect($credits->balanceFor($student->id, (int) $original->course_id))->toBe(1);

    // 安排补课：原班行改 makeup（原班展示不扣）→ 冲正 +1
    actingAs($this->admin)
        ->post('/admin/attendance/makeup', [
            'student_id' => $student->id,
            'original_class_id' => $original->id,
            'original_date' => '2026-09-05',
            'makeup_class_id' => $target->id,
            'makeup_date' => '2026-09-05',
        ])->assertRedirect();

    expect($credits->balanceFor($student->id, (int) $original->course_id))->toBe(2);

    $makeup = DB::table('makeup_classes')->where('student_id', $student->id)->first();

    // 完成补课：原班行 makeup（展示不扣）+ 补入班 makeup 扣 1
    actingAs($this->admin)
        ->post("/admin/attendance/makeup/{$makeup->id}/complete")
        ->assertRedirect();

    expect($credits->balanceFor($student->id, (int) $original->course_id))->toBe(1);

    $attendanceIds = AttendanceRecord::query()
        ->where('student_id', $student->id)
        ->onDate(Carbon::parse('2026-09-05'))
        ->pluck('id');

    $netDelta = (int) StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->whereIn('attendance_id', $attendanceIds)
        ->sum('lessons_delta');

    $targetConsume = StudentCreditLedger::query()
        ->where('student_id', $student->id)
        ->where('type', LedgerType::Consume->value)
        ->where('course_class_id', $target->id)
        ->whereIn('attendance_id', $attendanceIds)
        ->first();

    expect($netDelta)->toBe(-1)
        ->and($targetConsume)->not->toBeNull()
        ->and(StudentCreditLedger::query()
            ->where('student_id', $student->id)
            ->where('type', LedgerType::Adjust->value)
            ->where('remark', '考勤状态变更冲正')
            ->exists())->toBeTrue();
});

test('repair command deducts missing consume ledger and marks overdue', function () {
    ['student' => $student, 'class' => $class, 'record' => $record] = repairAttendanceSetup(0);

    $this->artisan('students:repair-attendance-credits')->assertSuccessful();

    $credits = app(CreditLedgerService::class);

    expect($credits->balanceFor($student->id, (int) $class->course_id))->toBe(-1);

    expect(StudentCreditLedger::query()->where([
        'student_id' => $student->id,
        'attendance_id' => $record->id,
        'type' => LedgerType::Consume->value,
        'lessons_delta' => -1,
    ])->exists())->toBeTrue()
        ->and(Enrollment::query()->where('student_id', $student->id)
            ->where('course_class_id', $class->id)->value('payment_status'))->toBe(PaymentStatus::Overdue);
});

test('repair command is idempotent when consume ledger already exists', function () {
    ['student' => $student, 'record' => $record] = repairAttendanceSetup(5);

    StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'course_id' => $record->courseClass->course_id,
        'course_class_id' => $record->course_class_id,
        'type' => LedgerType::Consume,
        'lessons_delta' => -1,
        'attendance_id' => $record->id,
        'remark' => '已有扣次',
    ]);
    DB::table('student_course_credits')
        ->where('student_id', $student->id)
        ->update(['lesson_credit' => 4]);

    $this->artisan('students:repair-attendance-credits')->assertSuccessful();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $record->courseClass->course_id))->toBe(4)
        ->and(StudentCreditLedger::query()
            ->where('attendance_id', $record->id)
            ->where('type', LedgerType::Consume->value)
            ->count())->toBe(1);
});

test('repair dry-run does not write changes', function () {
    ['student' => $student] = repairAttendanceSetup(0);

    $this->artisan('students:repair-attendance-credits', ['--dry-run' => true])->assertSuccessful();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, 1))->toBe(0)
        ->and(StudentCreditLedger::query()->where('student_id', $student->id)->count())->toBe(0);
});

test('repair deducts one credit per missing attendance record', function () {
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(20);

    AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => '2026-09-11',
        'status' => AttendanceStatus::Present,
    ]);
    AttendanceRecord::query()->create([
        'student_id' => $student->id,
        'course_class_id' => $class->id,
        'class_date' => '2026-09-12',
        'status' => AttendanceStatus::Present,
    ]);

    $this->artisan('students:repair-attendance-credits', [
        '--student' => $student->id,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('余额 20 → 19')
        ->expectsOutputToContain('余额 19 → 18')
        ->expectsOutputToContain('余额 18 → 17')
        ->assertSuccessful();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(20);

    $this->artisan('students:repair-attendance-credits', [
        '--student' => $student->id,
    ])->assertSuccessful();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(17)
        ->and(StudentCreditLedger::query()
            ->where('student_id', $student->id)
            ->where('type', LedgerType::Consume->value)
            ->count())->toBe(3);
});

test('expire-stale writes expire ledger for overdue lots only within balance', function () {
    // 购买 5 节（已过期）+ 消耗 2 → 余额 3，只核销 3
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(3);

    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'course_id' => $class->course_id,
        'course_class_id' => $class->id,
        'type' => 'purchase',
        'lessons_delta' => 5,
        'expires_at' => '2026-09-01',
        'remark' => '过期购买',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    // 余额修正为 3（购买 5 - 消耗 2）
    DB::table('student_course_credits')
        ->where('student_id', $student->id)
        ->update(['lesson_credit' => 3]);
    DB::table('student_credit_ledgers')->insert([
        'student_id' => $student->id,
        'course_id' => $class->course_id,
        'course_class_id' => $class->id,
        'type' => 'consume',
        'lessons_delta' => -2,
        'remark' => '已消耗',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->travelTo('2026-09-15');
    $this->artisan('credits:expire-stale')->assertSuccessful();

    expect(app(CreditLedgerService::class)->balanceFor($student->id, (int) $class->course_id))->toBe(0)
        ->and(StudentCreditLedger::query()->where([
            'student_id' => $student->id,
            'type' => LedgerType::Expire->value,
            'lessons_delta' => -3,
        ])->exists())->toBeTrue();
});

test('reverse-opening writes adjust ledger and syncs enrollment status', function () {
    // 老仓 ReverseOpeningCreditCommandTest 核心口径
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(10);

    $opening = StudentCreditLedger::query()->create([
        'student_id' => $student->id,
        'course_id' => $class->course_id,
        'course_class_id' => $class->id,
        'type' => LedgerType::Opening,
        'lessons_delta' => 10,
        'remark' => '系统回算',
    ]);
    // opening 未参与上面 lesson_credit=10 的口径——重设余额为 opening 起点后的实际值
    DB::table('student_course_credits')
        ->where('student_id', $student->id)
        ->update(['lesson_credit' => 10]);

    $credits = app(CreditLedgerService::class);

    // 已冲正守卫：重复冲正拒绝
    $credits->reverseOpening($opening);

    expect($credits->balanceFor($student->id, (int) $class->course_id))->toBe(0)
        ->and(StudentCreditLedger::query()->where('source_ledger_id', $opening->id)
            ->where('lessons_delta', -10)->exists())->toBeTrue();

    $credits->reverseOpening($opening);
})->throws(InvalidArgumentException::class, '已冲正');

test('overdue list includes enrollments with overdue monthly installments', function () {
    // 老仓 Wave3 月缴逾期名单用例移植
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(0);
    $classId = $class->id;

    DB::table('payment_installments')->insert([
        'student_id' => $student->id,
        'course_class_id' => $classId,
        'course_id' => $class->course_id,
        'installment_no' => 1,
        'installment_count' => 3,
        'package_lessons' => 0,
        'lessons_credited' => 2,
        'unit_price' => 100,
        'total_amount' => 0,
        'amount' => 200,
        'due_date' => '2026-09-30',
        'status' => 'overdue',
        'plan_opened_at' => now(),
        'note' => '第 1/3 月月缴',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $rows = app(OverdueQuery::class)->overdueStudents();
    $match = collect($rows)->first(
        fn (array $row) => (int) $row['student_id'] === $student->id
            && (int) $row['class_id'] === $classId,
    );

    expect($match)->not->toBeNull()
        ->and((float) $match['installment_overdue_amount'])->toBe(200.0)
        // 应收口径 = max(锚点应收 1000, 月缴逾期 200)
        ->and((float) $match['unpaid_amount'])->toBe(1000.0)
        ->and($match['billing_mode'])->toBe('full');

    // 页面渲染
    actingAs($this->admin)
        ->get('/admin/billing/overdue')
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) {
            $page->component('billing/Overdue/Index')
                ->where('statistics.total_overdue_count', 1);
        });
});

test('overdue list negative balance shows settlement amount', function () {
    // 负余额 -2 × ¥50 = 结算口径 100；应收口径按锚点
    ['student' => $student, 'class' => $class] = repairAttendanceSetup(-2);

    $rows = app(OverdueQuery::class)->overdueStudents();
    $match = collect($rows)->first(
        fn (array $row) => (int) $row['student_id'] === $student->id,
    );

    expect($match)->not->toBeNull()
        ->and($match['settlement_lessons'])->toBe(2)
        ->and((float) $match['settlement_amount'])->toBe(100.0)
        ->and((float) $match['unpaid_amount'])->toBeGreaterThan(0.0);
});
