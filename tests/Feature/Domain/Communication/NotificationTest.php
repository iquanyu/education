<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Communication\Data\NotificationType;
use App\Domain\Communication\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->staff = User::factory()->role(UserRole::Staff)->create();
    $this->teacherUser = User::factory()->role(UserRole::Teacher)->create();
});

/**
 * 通知中心（老仓 NotificationStoreTest + 所有权行为移植）。
 */
test('admin 可发送通知且 notifiable morph 指向接收人', function () {
    actingAs($this->admin)
        ->post('/admin/notifications', [
            'user_id' => $this->staff->id,
            'type' => 'system',
            'title' => '测试通知',
            'content' => '通知正文',
            'link' => '/admin',
        ])
        ->assertRedirect('/admin/notifications')
        ->assertSessionHas('success');

    $notification = Notification::query()->where('user_id', $this->staff->id)->first();

    expect($notification)->not->toBeNull()
        ->and($notification->title)->toBe('测试通知')
        ->and($notification->type)->toBe(NotificationType::System)
        ->and($notification->notifiable_type)->toBe(User::class)
        ->and($notification->notifiable_id)->toBe($this->staff->id);
});

test('teacher 无权发送通知', function () {
    actingAs($this->teacherUser)
        ->get('/admin/notifications/create')
        ->assertForbidden();

    actingAs($this->teacherUser)
        ->post('/admin/notifications', [
            'user_id' => $this->staff->id,
            'type' => 'system',
            'title' => '越权通知',
            'content' => '正文',
        ])
        ->assertForbidden();
});

test('通知列表只可见本人通知并可按未读筛选', function () {
    Notification::query()->create([
        'user_id' => $this->teacherUser->id,
        'type' => 'class',
        'title' => '明日上课',
        'content' => '明天有课',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->teacherUser->id,
    ]);
    Notification::query()->create([
        'user_id' => $this->admin->id,
        'type' => 'system',
        'title' => '他人通知',
        'content' => '不可见',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->admin->id,
    ]);

    actingAs($this->teacherUser)
        ->get('/admin/notifications?is_read=false')
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('notifications/Index')
                ->has('notifications.data', 1)
                ->where('notifications.data.0.title', '明日上课')
                ->where('stats.unread', 1),
        );
});

test('查看详情即标记已读，读全部与删除只作用于本人', function () {
    $own = Notification::query()->create([
        'user_id' => $this->teacherUser->id,
        'type' => 'system',
        'title' => '第一条',
        'content' => '内容',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->teacherUser->id,
    ]);
    Notification::query()->create([
        'user_id' => $this->teacherUser->id,
        'type' => 'payment',
        'title' => '第二条',
        'content' => '内容',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->teacherUser->id,
    ]);
    $others = Notification::query()->create([
        'user_id' => $this->admin->id,
        'type' => 'system',
        'title' => '他人',
        'content' => '内容',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->admin->id,
    ]);

    actingAs($this->teacherUser)
        ->get("/admin/notifications/{$own->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('notifications/Show'));

    expect($own->fresh()->is_read)->toBeTrue()
        ->and($own->fresh()->read_at)->not->toBeNull();

    // 他人通知 403
    actingAs($this->teacherUser)
        ->get("/admin/notifications/{$others->id}")
        ->assertForbidden();

    // 全部已读只影响本人
    actingAs($this->teacherUser)
        ->post('/admin/notifications/read-all')
        ->assertRedirect();

    expect(Notification::query()->where('user_id', $this->teacherUser->id)->where('is_read', false)->count())->toBe(0)
        ->and($others->fresh()->is_read)->toBeFalse();

    // 删除本人通知
    actingAs($this->teacherUser)
        ->delete("/admin/notifications/{$own->id}")
        ->assertRedirect();

    expect(Notification::query()->whereKey($own->id)->exists())->toBeFalse();

    // 删除他人通知 403
    actingAs($this->teacherUser)
        ->delete("/admin/notifications/{$others->id}")
        ->assertForbidden();
});

test('批量删除只作用于本人通知', function () {
    $own = Notification::query()->create([
        'user_id' => $this->teacherUser->id,
        'type' => 'system',
        'title' => '本人',
        'content' => '内容',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->teacherUser->id,
    ]);
    $others = Notification::query()->create([
        'user_id' => $this->admin->id,
        'type' => 'system',
        'title' => '他人',
        'content' => '内容',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->admin->id,
    ]);

    actingAs($this->teacherUser)
        ->post('/admin/notifications/bulk-delete', ['ids' => [$own->id, $others->id]])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Notification::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(Notification::query()->whereKey($others->id)->exists())->toBeTrue();
});
