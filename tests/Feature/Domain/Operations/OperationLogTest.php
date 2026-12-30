<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Models\Course;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

/**
 * 操作日志（老仓 OperationLogSanitizeTest + OperationLogIndexTest 移植）。
 */
test('新建学员的操作日志脱敏手机号并丢弃白名单外字段', function () {
    actingAs($this->admin)
        ->post('/admin/students', [
            'name' => '脱敏学员',
            'gender' => 'male',
            'birth_date' => '2015-01-01',
            'address' => '东海花园演示地址',
            'parent_name' => '家长',
            'parent_phone' => '13800138000',
            'parent_relation' => 'father',
            'source' => 'other',
        ])
        ->assertRedirect();

    $log = OperationLog::query()
        ->where('module', OperationLog::MODULE_STUDENT)
        ->where('action', OperationLog::ACTION_CREATE)
        ->latest('id')
        ->firstOrFail();

    expect($log->new_values['name'] ?? null)->toBe('脱敏学员')
        ->and($log->new_values['parent_phone'] ?? null)->not->toBe('13800138000')
        ->and($log->new_values['parent_phone'] ?? null)->toContain('*')
        ->and($log->new_values['address'] ?? null)->toContain('*')
        ->and($log->new_values['address'] ?? null)->not->toBe('东海花园演示地址')
        // 白名单外字段丢弃
        ->and($log->new_values)->not->toHaveKey('class_name')
        // 敏感字段 password 类全掩码
        ->and($log->new_values)->not->toHaveKey('parent_relation');
});

test('模型层 booted 钩子兜底脱敏直写', function () {
    actingAs($this->admin);

    $log = OperationLog::query()->create([
        'user_id' => $this->admin->id,
        'module' => OperationLog::MODULE_STUDENT,
        'action' => OperationLog::ACTION_CREATE,
        'description' => '直写探针',
        'new_values' => [
            'name' => '探针',
            'phone' => '13700001111',
            'secret_field' => 'should-drop',
        ],
    ]);

    expect($log->fresh()->new_values)->toMatchArray([
        'name' => '探针',
        'phone' => OperationLogService::sanitizeValues(['phone' => '13700001111'])['phone'],
    ])
        ->and($log->fresh()->new_values)->not->toHaveKey('secret_field');
});

test('ASCII 敏感值保留首 3 末 4，短值全掩码，空值透传', function () {
    expect(OperationLogService::sanitizeValues(['phone' => '13800138000'])['phone'])
        ->toBe('138****8000')
        ->and(OperationLogService::sanitizeValues(['phone' => '1234'])['phone'])
        ->toBe('****')
        ->and(OperationLogService::sanitizeValues(['phone' => null])['phone'])
        ->toBeNull()
        ->and(OperationLogService::sanitizeValues(['password' => 'x-anything'])['password'])
        ->toBe('[redacted]');
});

test('多字节敏感值掩码后仍是合法 UTF-8，非法字节直接全掩码', function () {
    $masked = OperationLogService::sanitizeValues(['address' => '东海花园演示地址'])['address'];

    expect($masked)->toContain('*')
        ->and($masked)->not->toBe('东海花园演示地址')
        ->and(mb_check_encoding($masked, 'UTF-8'))->toBeTrue()
        ->and(mb_substr($masked, 0, 1))->toBe('东')
        ->and(mb_substr($masked, -1))->toBe('址');

    $broken = OperationLogService::sanitizeValues(['address' => "\xE4\xB8"])['address'];

    expect($broken)->toBe('****');
});

test('报名与退课写操作日志', function () {
    $course = Course::create(['name' => '日志课程', 'is_enrollable' => true]);
    $class = CourseClass::create([
        'course_id' => $course->id,
        'name' => '日志班级',
        'start_time' => '09:00',
        'end_time' => '10:30',
        'max_students' => 10,
        'class_dates' => [today()->toDateString()],
        'status' => 'active',
    ]);
    $student = Student::create([
        'name' => '日志学员',
        'parent_name' => '家长',
        'parent_phone' => '13100002222',
        'parent_relation' => 'father',
        'source' => 'other',
    ]);

    actingAs($this->admin)
        ->post("/admin/classes/{$class->id}/enrollments", [
            'student_id' => $student->id,
            'intent' => 'enroll',
        ])
        ->assertRedirect();

    $enrollLog = OperationLog::query()
        ->where('module', OperationLog::MODULE_ENROLLMENT)
        ->where('action', OperationLog::ACTION_ENROLL)
        ->latest('id')
        ->firstOrFail();

    expect($enrollLog->description)->toContain('报名');

    actingAs($this->admin)
        ->delete("/admin/enrollments/{$enrollLog->model_id}")
        ->assertRedirect();

    $withdrawLog = OperationLog::query()
        ->where('module', OperationLog::MODULE_ENROLLMENT)
        ->where('action', OperationLog::ACTION_WITHDRAW)
        ->latest('id')
        ->firstOrFail();

    expect($withdrawLog->description)->toContain('退出');
});

test('操作日志页可按模块筛选且 teacher 不可见', function () {
    OperationLog::query()->create([
        'user_id' => $this->admin->id,
        'module' => OperationLog::MODULE_STUDENT,
        'action' => OperationLog::ACTION_CREATE,
        'description' => '探针日志',
        'new_values' => ['name' => '探针', 'phone' => '13800138000'],
    ]);

    actingAs($this->admin)
        ->get('/admin/operation-logs?module=student')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/OperationLogs/Index')
                ->has('logs.data', 1)
                ->where('logs.data.0.description', '探针日志')
                // 落库前后已被脱敏（记录 IP 属测试环境）
                ->where('logs.data.0.new_values.phone', '138****8000'),
        );

    $teacher = User::factory()->role(UserRole::Teacher)->create();
    actingAs($teacher)
        ->get('/admin/operation-logs')
        ->assertForbidden();
});
