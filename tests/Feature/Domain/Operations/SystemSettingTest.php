<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Models\Setting;
use App\Domain\Operations\Services\SettingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    app(SettingService::class)->forgetCache();
});

/**
 * 系统参数中心（老仓 FeatureOptimizationBatch13Test 移植，目录按新仓裁剪）。
 */
test('参数中心页列出可编辑参数分组', function () {
    actingAs($this->admin)
        ->get('/admin/system-settings')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('operations/Settings/Index')
                ->has('groups')
                ->where('groups.0.fields.0.key', fn ($key) => is_string($key) && str_contains($key, '.')),
        );
});

test('保存参数即时覆盖 config 且页面显示已覆盖', function () {
    expect(config('attendance.backfill_days'))->toBe(30)
        ->and(config('edu.dashboard.upcoming_class_days'))->toBe(7);

    $service = app(SettingService::class);
    $payload = [];
    foreach ($service->catalog() as $item) {
        $payload[$item['key']] = match ($item['key']) {
            'attendance.backfill_days' => 14,
            'edu.dashboard.upcoming_class_days' => 10,
            default => $item['min'] === 0 ? 0 : max($item['min'], (int) config($item['key'])),
        };
    }

    actingAs($this->admin)
        ->put('/admin/system-settings', ['settings' => $payload])
        ->assertRedirect('/admin/system-settings')
        ->assertSessionHas('success');

    expect(Setting::query()->where('key', 'attendance.backfill_days')->value('value'))->toBe('14')
        ->and(config('attendance.backfill_days'))->toBe(14)
        ->and(config('edu.dashboard.upcoming_class_days'))->toBe(10);

    // 保存动作本身写操作日志
    expect(
        OperationLog::query()
            ->where('module', OperationLog::MODULE_SYSTEM)
            ->where('action', OperationLog::ACTION_UPDATE)
            ->where('description', '更新系统参数')
            ->exists(),
    )->toBeTrue();

    actingAs($this->admin)
        ->get('/admin/system-settings')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page->where('groups', function ($groups) {
                $flat = collect($groups)->flatMap(fn ($g) => $g['fields']);
                $backfill = $flat->firstWhere('key', 'attendance.backfill_days');
                $upcoming = $flat->firstWhere('key', 'edu.dashboard.upcoming_class_days');

                return $backfill
                    && $backfill['value'] === 14
                    && $backfill['is_overridden'] === true
                    && $upcoming
                    && $upcoming['value'] === 10;
            }),
        );
});

test('目录外与超范围参数被拒绝且不落库', function () {
    $service = app(SettingService::class);
    $payload = [];
    foreach ($service->catalog() as $item) {
        $payload[$item['key']] = (int) config($item['key']);
    }
    $payload['attendance.backfill_days'] = 9999;
    $payload['edu.unknown_key'] = 1;

    actingAs($this->admin)
        ->put('/admin/system-settings', ['settings' => $payload])
        ->assertSessionHasErrors(['settings.attendance.backfill_days', 'settings']);

    expect(Setting::query()->count())->toBe(0);
});

test('teacher 不可进入参数中心', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    actingAs($teacher)
        ->get('/admin/system-settings')
        ->assertForbidden();

    actingAs($teacher)
        ->put('/admin/system-settings', ['settings' => []])
        ->assertForbidden();
});
