<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Models\StudentDiscount;
use App\Domain\Billing\Services\DiscountRuleService;
use App\Domain\Billing\Services\DiscountService;
use App\Domain\Billing\Services\StudentDiscountService;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->rules = app(DiscountRuleService::class);
    $this->discounts = app(StudentDiscountService::class);
});

function discountStudent(): Student
{
    return Student::create([
        'name' => '优惠学员', 'gender' => 'female', 'parent_relation' => 'mother', 'source' => 'other',
    ]);
}

test('优惠规则 CRUD 与已用规则删除防线', function () {
    $rule = $this->rules->store([
        'name' => '早鸟优惠',
        'discount_type' => 'percent',
        'discount_value' => 85,
        'tax_base' => 'receivable',
        'scope' => 'global',
        'max_usage' => 10,
        'is_active' => true,
    ]);
    expect($rule->discount_value)->toBe('85.00')
        ->and($rule->scope_id)->toBeNull();

    // 重名拒绝
    $this->rules->store(['name' => '早鸟优惠', 'discount_type' => 'fixed', 'discount_value' => 100, 'tax_base' => 'receivable', 'scope' => 'global', 'is_active' => true]);
})->throws(ValidationException::class);

test('优惠规则校验：折扣越界与课程范围指向不存在', function (array $payload) {
    $this->rules->store(array_merge([
        'name' => '校验用例',
        'discount_type' => 'percent',
        'discount_value' => 85,
        'tax_base' => 'receivable',
        'scope' => 'global',
        'is_active' => true,
    ], $payload));
})->with([
    '折扣超上限' => [['discount_value' => 100]],
    '折扣低于下限' => [['discount_value' => 0]],
    '课程范围缺指向' => [['scope' => 'course']],
    '班级范围指向不存在' => [['scope' => 'class', 'scope_id' => 99999]],
    '结束早于开始' => [['start_date' => '2027-02-01', 'end_date' => '2027-01-01']],
])->throws(ValidationException::class);

test('优惠规则课程范围解析 scope_id', function () {
    $course = Course::create([
        'name' => '范围课程', 'lesson_price' => 40, 'total_lessons' => 20, 'is_enrollable' => true,
    ]);

    $rule = $this->rules->store([
        'name' => '课程专属',
        'discount_type' => 'fixed',
        'discount_value' => 50,
        'tax_base' => 'list_price',
        'scope' => 'course',
        'scope_id' => $course->id,
        'is_active' => true,
    ]);
    expect((int) $rule->scope_id)->toBe((int) $course->id)
        ->and($rule->tax_base)->toBe('list_price');

    // 列表展示（HTTP）
    actingAs($this->admin)->get('/admin/discount-rules')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rules.0.name', '课程专属')
            ->where('rules.0.scope_label', '课程：范围课程'));

    // 更新改回全局
    $this->rules->update($rule, [
        'name' => '课程专属', 'discount_type' => 'fixed', 'discount_value' => 50,
        'tax_base' => 'list_price', 'scope' => 'global', 'is_active' => false,
    ]);
    expect($rule->fresh()->scope_id)->toBeNull()
        ->and($rule->fresh()->is_active)->toBeFalse();

    // 未使用可删
    $this->rules->destroy($rule->fresh());
    expect(DiscountRule::query()->count())->toBe(0);
});

test('已用规则只能停用不能删除', function () {
    $rule = $this->rules->store([
        'name' => '已用规则', 'discount_type' => 'fixed', 'discount_value' => 200,
        'tax_base' => 'receivable', 'scope' => 'global', 'is_active' => true,
    ]);
    $rule->update(['used_count' => 1]);

    $this->rules->destroy($rule->fresh());
})->throws(ValidationException::class);

test('学员优惠 CRUD 与同范围冲突防线', function () {
    $student = discountStudent();
    $class = CourseClass::create([
        'course_id' => Course::create(['name' => '优惠课', 'lesson_price' => 40, 'total_lessons' => 20, 'is_enrollable' => true])->id,
        'name' => '优惠一班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2027-02-01'], 'status' => 'active',
    ]);

    $discount = $this->discounts->store([
        'student_id' => $student->id,
        'course_class_id' => null,
        'discount_type' => 'fixed',
        'discount_value' => 200,
        'discount_note' => '老带新',
        'is_active' => true,
    ]);
    expect((float) $discount->discount_value)->toBe(200.0)
        ->and($discount->course_class_id)->toBeNull();

    // 同学员同范围（全局）冲突拒绝
    $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'percent', 'discount_value' => 90, 'is_active' => true,
    ]);
})->throws(ValidationException::class);

test('学员优惠班级专属与全局可并存，停用后可再建', function () {
    $student = discountStudent();
    $class = CourseClass::create([
        'course_id' => Course::create(['name' => '并存课', 'lesson_price' => 40, 'total_lessons' => 20, 'is_enrollable' => true])->id,
        'name' => '并存一班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2027-02-01'], 'status' => 'active',
    ]);

    $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'fixed', 'discount_value' => 200, 'is_active' => true,
    ]);

    // 班级专属与全局并存 OK
    $classDiscount = $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => $class->id,
        'discount_type' => 'percent', 'discount_value' => 80, 'is_active' => true,
    ]);
    expect(StudentDiscount::query()->where('student_id', $student->id)->count())->toBe(2);

    // 停用全局后可再建全局
    StudentDiscount::query()->whereNull('course_class_id')->update(['is_active' => false]);
    $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'fixed', 'discount_value' => 100, 'is_active' => true,
    ]);
    expect(StudentDiscount::query()->where('student_id', $student->id)->whereNull('course_class_id')->count())->toBe(2);

    // 删除班级专属
    $this->discounts->destroy($classDiscount);
    expect(StudentDiscount::query()->whereKey($classDiscount->id)->exists())->toBeFalse();
});

test('管理页 HTTP 全链路：学员优惠建改删', function () {
    $student = discountStudent();

    actingAs($this->admin)
        ->get('/admin/student-discounts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('students.0.id', $student->id)
            ->where('students.0.name', '优惠学员'));

    actingAs($this->admin)
        ->post('/admin/student-discounts', [
            'student_id' => $student->id,
            'discount_type' => 'fixed',
            'discount_value' => 300,
            'discount_note' => '介绍学员',
        ])
        ->assertRedirect();

    $discount = StudentDiscount::query()->where('student_id', $student->id)->sole();
    expect((float) $discount->discount_value)->toBe(300.0);

    actingAs($this->admin)
        ->put("/admin/student-discounts/{$discount->id}", [
            'student_id' => $student->id,
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'discount_note' => '介绍学员（调整）',
            'is_active' => false,
        ])
        ->assertRedirect();
    expect((float) $discount->fresh()->discount_value)->toBe(100.0)
        ->and($discount->fresh()->is_active)->toBeFalse();

    actingAs($this->admin)
        ->delete("/admin/student-discounts/{$discount->id}")
        ->assertRedirect();
    expect(StudentDiscount::query()->count())->toBe(0);
});

test('缴费向导 discounts 端点：公共规则带 label + 学员个人优惠置顶选项', function () {
    $student = Student::create([
        'name' => '半价学员', 'gender' => 'female', 'parent_relation' => 'mother', 'source' => 'other',
    ]);
    $course = Course::create(['name' => '向导课', 'lesson_price' => 40, 'total_lessons' => 35, 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id, 'name' => '向导一班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2027-02-01'], 'status' => 'active',
    ]);
    $this->rules->store([
        'name' => '向导规则', 'discount_type' => 'percent', 'discount_value' => 85,
        'tax_base' => 'receivable', 'scope' => 'global', 'is_active' => true,
    ]);
    $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'fixed', 'discount_value' => 700,
        'discount_note' => '半价优惠', 'is_active' => true,
    ]);

    $response = actingAs($this->admin)
        ->get('/admin/billing/payments/discounts?student_id='.$student->id.'&course_class_id='.$class->id.'&amount=1000')
        ->assertOk()
        ->json();

    // 公共规则：label 组装（85 → 8.5折优惠）
    expect($response['discounts'])->toHaveCount(1)
        ->and($response['discounts'][0]['label'])->toBe('8.5折优惠');

    // 个人优惠：负 id 选项 + 试算（1000 - 700 = 300）
    expect($response['student_discount'])->not->toBeNull()
        ->and($response['student_discount']['id'])->toBeLessThan(0)
        ->and($response['student_discount']['name'])->toBe('学员个人优惠（半价优惠）')
        ->and($response['student_discount']['label'])->toBe('减免700元')
        ->and($response['student_discount']['discount_amount'])->toBe(700)
        ->and($response['student_discount']['final_amount'])->toBe(300)
        ->and($response['student_discount']['is_personal'])->toBeTrue();
});

test('结课欠费路径：杨凯棋场景 discounts 端点照常带出个人优惠', function () {
    $student = Student::create([
        'name' => '欠费半价学员', 'gender' => 'male', 'parent_relation' => 'mother', 'source' => 'other',
    ]);
    $course = Course::create(['name' => '结课课', 'lesson_price' => 40, 'total_lessons' => 35, 'is_enrollable' => true]);
    $course->update(['status' => 'finished']);
    $class = CourseClass::create([
        'course_id' => $course->id, 'name' => '结课班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2026-12-01'], 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'course_class_id' => $class->id, 'course_id' => $course->id, 'student_id' => $student->id,
        'status' => 'finished', 'payment_status' => 'overdue', 'enrolled_at' => '2026-09-06',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('student_course_credits')->insert([
        'student_id' => $student->id, 'course_id' => $course->id, 'lesson_credit' => -25,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'fixed', 'discount_value' => 700,
        'discount_note' => '半价优惠', 'is_active' => true,
    ]);

    $response = actingAs($this->admin)
        ->get('/admin/billing/payments/discounts?student_id='.$student->id.'&course_class_id='.$class->id.'&amount=1000')
        ->assertOk()
        ->json();

    // 25 节 × 40 = 1000 的欠费报价，个人优惠 -700 → 实收 300
    expect($response['student_discount'])->not->toBeNull()
        ->and($response['student_discount']['final_amount'])->toBe(300);
});

test('学员个人优惠封顶价模型：min(本次应收, 总价按折扣换算)', function () {
    $student = Student::create([
        'name' => '封顶学员', 'gender' => 'female', 'parent_relation' => 'mother', 'source' => 'other',
    ]);
    $course = Course::create(['name' => '封顶课', 'lesson_price' => 40, 'total_lessons' => 35, 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id, 'name' => '封顶一班', 'start_time' => '09:00', 'end_time' => '10:30',
        'max_students' => 20, 'class_dates' => ['2027-02-01'], 'status' => 'active',
    ]);
    $percent = $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => null,
        'discount_type' => 'percent', 'discount_value' => 50, 'is_active' => true,
    ]);
    $fixed = $this->discounts->store([
        'student_id' => $student->id, 'course_class_id' => $class->id,
        'discount_type' => 'fixed', 'discount_value' => 200, 'is_active' => true,
    ]);

    $svc = app(DiscountService::class);

    // percent50 总价 1400 → 封顶 700：欠费 1000 → 收 700；不足封顶 400 → 按实际
    $r = $svc->calculateFromStudentDiscount(1000.0, $percent, 1400.0);
    expect($r['final_amount'])->toBe(700.0)->and($r['discount_amount'])->toBe(300.0);
    $r = $svc->calculateFromStudentDiscount(400.0, $percent, 1400.0);
    expect($r['final_amount'])->toBe(400.0)->and($r['discount_amount'])->toBe(0.0);
    // 整期缴清 1400 → 700
    $r = $svc->calculateFromStudentDiscount(1400.0, $percent, 1400.0);
    expect($r['final_amount'])->toBe(700.0);

    // fixed200 总价 1400 → 封顶 1200：整期 1400 → 1200；部分 1000（未到封顶）→ 按实际
    $r = $svc->calculateFromStudentDiscount(1400.0, $fixed, 1400.0);
    expect($r['final_amount'])->toBe(1200.0)->and($r['discount_amount'])->toBe(200.0);
    $r = $svc->calculateFromStudentDiscount(1000.0, $fixed, 1400.0);
    expect($r['final_amount'])->toBe(1000.0)->and($r['discount_amount'])->toBe(0.0);

    // 无整包价兜底：按应收打折（percent50 × 1000 = 500）
    $r = $svc->calculateFromStudentDiscount(1000.0, $percent, null);
    expect($r['final_amount'])->toBe(500.0);

    // 向导端点带 list_amount：该学员在 class 上有班级专属 fixed200（压倒全局 percent50），
    // 封顶 1400-200=1200，欠费 1000 未到封顶 → 按实际收 1000
    $response = actingAs($this->admin)
        ->get('/admin/billing/payments/discounts?student_id='.$student->id.'&course_class_id='.$class->id.'&amount=1000&list_amount=1400')
        ->assertOk()
        ->json();
    expect($response['student_discount']['id'])->toBeLessThan(0)
        ->and($response['student_discount']['final_amount'])->toBe(1000)
        ->and($response['student_discount']['discount_amount'])->toBe(0);
});
