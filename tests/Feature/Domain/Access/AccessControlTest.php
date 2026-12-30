<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Access\Services\AccessControl;
use App\Models\User;

/**
 * 角色能力矩阵（重构方案 §2.5 + 验收清单「三角色登录后可见范围正确」）。
 */
beforeEach(function () {
    $this->control = app(AccessControl::class);
});

test('三角色均可进后台', function () {
    foreach (UserRole::cases() as $role) {
        $user = User::factory()->role($role)->create();

        expect($user->canAccessAdmin())->toBeTrue()
            ->and($this->control->canViewTeaching($user))->toBeTrue();
    }
});

test('无角色账号被拒于后台之外', function () {
    $user = User::factory()->create(['role' => null]);

    expect($user->canAccessAdmin())->toBeFalse()
        ->and($user->canManageOperations())->toBeFalse();
});

test('运营管理能力仅 admin/staff', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();
    $staff = User::factory()->role(UserRole::Staff)->create();
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    expect($this->control->canManage($admin))->toBeTrue()
        ->and($this->control->canManage($staff))->toBeTrue()
        ->and($this->control->canManage($teacher))->toBeFalse();
});

test('PII 全量可见性：admin/staff 全量，teacher 脱敏', function () {
    $admin = User::factory()->role(UserRole::Admin)->create();
    $staff = User::factory()->role(UserRole::Staff)->create();
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    expect($this->control->canViewFullPii($admin))->toBeTrue()
        ->and($this->control->canViewFullPii($staff))->toBeTrue()
        ->and($this->control->canViewFullPii($teacher))->toBeFalse();
});

test('Gate 前置拦截：无角色账号任何后台 ability 一律 false', function () {
    $user = User::factory()->create(['role' => null]);

    expect($user->can('teaching.view'))->toBeFalse()
        ->and($user->can('operations.manage'))->toBeFalse();
});

test('Gate 能力按矩阵放行', function () {
    $teacher = User::factory()->role(UserRole::Teacher)->create();

    expect($teacher->can('teaching.view'))->toBeTrue()
        ->and($teacher->can('operations.manage'))->toBeFalse();
});
