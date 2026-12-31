<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Student\Models\Student;
use App\Domain\Student\Models\StudentCustomTag;
use App\Domain\Student\Services\StudentCustomTagService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
    $this->service = app(StudentCustomTagService::class);
});

test('标签字典 CRUD 与重名校验', function () {
    $vip = $this->service->store('VIP学员');
    expect($vip->name)->toBe('VIP学员');

    // 重名拒绝
    $this->service->store('VIP学员');
})->throws(ValidationException::class);

test('学员打标：同步覆盖 + 批量取名', function () {
    $vip = $this->service->store('VIP学员');
    $key = $this->service->store('重点学员');

    $student = Student::create([
        'name' => '标签学员', 'gender' => 'female', 'parent_relation' => 'mother', 'source' => 'other',
    ]);

    // 打标
    $this->service->syncForStudent($student, [(int) $vip->id, (int) $key->id]);
    expect($student->customTags()->pluck('name')->all())->toBe(['VIP学员', '重点学员']);

    // 覆盖同步（去掉一个）
    $this->service->syncForStudent($student, [(int) $vip->id]);
    expect($student->customTags()->pluck('name')->all())->toBe(['VIP学员']);

    // 非法 tag id 被过滤
    $this->service->syncForStudent($student, [99999]);
    expect($student->customTags()->count())->toBe(0);

    // 批量取名
    $student2 = Student::create([
        'name' => '标签学员乙', 'gender' => 'male', 'parent_relation' => 'mother', 'source' => 'other',
    ]);
    $this->service->syncForStudent($student2, [(int) $key->id]);
    $map = $this->service->namesForStudents([(int) $student->id, (int) $student2->id]);
    expect($map)->toBe([(int) $student2->id => [['id' => (int) $key->id, 'name' => '重点学员']]]);
});

test('学员表单保存标签 + 列表/详情展示', function () {
    $vip = $this->service->store('VIP学员');

    // 新建学员带标签
    actingAs($this->admin)
        ->post('/admin/students', [
            'name' => '带标签学员',
            'gender' => 'female',
            'parent_relation' => 'mother',
            'source' => 'other',
            'tag_ids' => [(int) $vip->id],
        ])
        ->assertRedirect();

    $student = Student::query()->where('name', '带标签学员')->sole();
    expect($student->customTags()->pluck('name')->all())->toBe(['VIP学员']);

    // 列表展示标签
    actingAs($this->admin)
        ->get('/admin/students')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('students.data.0.customTags', [['id' => $vip->id, 'name' => 'VIP学员']]));

    // 详情展示标签
    actingAs($this->admin)
        ->get("/admin/students/{$student->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('customTags.0.name', 'VIP学员'));

    // 编辑去标
    actingAs($this->admin)
        ->put("/admin/students/{$student->id}", [
            'name' => '带标签学员',
            'gender' => 'female',
            'parent_relation' => 'mother',
            'source' => 'other',
            'tag_ids' => [],
        ])
        ->assertRedirect();

    expect($student->fresh()->customTags()->count())->toBe(0);
});

test('标签管理页 CRUD', function () {
    actingAs($this->admin)->get('/admin/student-tags')->assertOk();

    actingAs($this->admin)
        ->post('/admin/student-tags', ['name' => '潜力股'])
        ->assertRedirect();
    $tag = StudentCustomTag::query()->where('name', '潜力股')->sole();

    actingAs($this->admin)
        ->put("/admin/student-tags/{$tag->id}", ['name' => '潜力股2'])
        ->assertRedirect();
    expect($tag->fresh()->name)->toBe('潜力股2');

    actingAs($this->admin)
        ->delete("/admin/student-tags/{$tag->id}")
        ->assertRedirect();
    expect(StudentCustomTag::query()->count())->toBe(0);
});
