<?php

use App\Domain\Access\Data\UserRole;
use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Examination\Models\ExamSkillItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->role(UserRole::Admin)->create();
});

test('admin can list exam skill items with stats', function () {
    $reading = ExamSkillCategory::create(['name' => '阅读题型', 'sort' => 0]);
    $sentence = ExamSkillCategory::create(['name' => '句式转换', 'sort' => 0]);

    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $sentence->id,
        'name' => '缩句',
        'sort' => 0,
    ]);
    ExamSkillItem::create([
        'exam_skill_category_id' => $reading->id,
        'name' => '总结段意',
        'sort' => 0,
    ]);

    $exam = Exam::query()->create([
        'name' => '统计用考试',
        'exam_type' => ExamType::Other,
        'exam_date' => '2026-11-15',
    ]);
    $exam->skillItems()->attach($item->id, ['grade' => '四年级']);

    actingAs($this->admin)
        ->get(route('admin.exam-skill-items.index', [
            'category' => $sentence->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/SkillItems/Index')
            ->where('filters.category', (string) $sentence->id)
            ->has('items', 1)
            ->where('items.0.name', '缩句')
            ->where('stats.items_total', 2)
            ->where('stats.categories_total', 2)
            ->where('stats.attachments_total', 1)
            ->has('stats.by_category', 2)
            ->has('stats.by_grade')
            ->has('items.0.grade_affinity')
        );
});

test('grade affinity uses exam skill pivot grades', function () {
    $category = ExamSkillCategory::create(['name' => '句式转换', 'sort' => 0]);
    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '缩句',
        'sort' => 0,
    ]);

    $examA = Exam::query()->create([
        'name' => '四年级场次',
        'exam_type' => ExamType::Other,
        'exam_date' => '2026-11-16',
    ]);
    $examB = Exam::query()->create([
        'name' => '五年级场次',
        'exam_type' => ExamType::Monthly,
        'exam_date' => '2026-11-17',
    ]);
    $examA->skillItems()->attach($item->id, ['grade' => '四年级']);
    $examB->skillItems()->attach($item->id, ['grade' => '五年级']);

    actingAs($this->admin)
        ->get(route('admin.exam-skill-items.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/SkillItems/Index')
            ->where('items', function ($items) use ($item) {
                $row = collect($items)->firstWhere('id', $item->id);
                if ($row === null) {
                    return false;
                }

                $affinity = collect($row['grade_affinity'] ?? []);

                return $affinity->contains(fn ($entry) => $entry['grade'] === '四年级' && (int) $entry['exams_count'] === 1)
                    && $affinity->contains(fn ($entry) => $entry['grade'] === '五年级' && (int) $entry['exams_count'] === 1);
            })
            ->where('stats.by_grade', function ($rows) use ($category) {
                $grades = collect($rows);

                $grade4 = $grades->firstWhere('grade', '四年级');
                $grade5 = $grades->firstWhere('grade', '五年级');
                if ($grade4 === null || $grade5 === null) {
                    return false;
                }

                $cat4 = collect($grade4['categories'] ?? [])->firstWhere('id', $category->id);
                $cat5 = collect($grade5['categories'] ?? [])->firstWhere('id', $category->id);

                return $cat4 !== null
                    && (int) $cat4['exams_count'] === 1
                    && (int) $grade4['exams_count'] === 1
                    && (int) $grade4['attachments_count'] === 1
                    && $cat5 !== null
                    && (int) $cat5['exams_count'] === 1
                    && (int) $grade5['exams_count'] === 1
                    && (int) $grade5['attachments_count'] === 1;
            })
        );
});

test('grade stats include catalog associations without exam attachments', function () {
    $category = ExamSkillCategory::create(['name' => '句式转换', 'sort' => 0]);
    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '缩句',
        'sort' => 0,
    ]);
    $item->syncGrades(['六年级']);

    actingAs($this->admin)
        ->get(route('admin.exam-skill-items.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/SkillItems/Index')
            ->where('stats.by_grade', function ($rows) use ($category, $item) {
                $grade6 = collect($rows)->firstWhere('grade', '六年级');
                if ($grade6 === null) {
                    return false;
                }

                $cat = collect($grade6['categories'] ?? [])->firstWhere('id', $category->id);
                $listed = collect($cat['items'] ?? [])->firstWhere('id', $item->id);

                return (int) $grade6['catalog_items_count'] === 1
                    && (int) $grade6['exams_count'] === 0
                    && (int) $grade6['attachments_count'] === 0
                    && $listed !== null
                    && (int) $listed['exams_count'] === 0;
            })
        );
});

test('admin can create exam skill category and item', function () {
    actingAs($this->admin)
        ->post(route('admin.exam-skill-categories.store'), [
            'name' => '基础知识',
            'sort' => 2,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $category = ExamSkillCategory::query()->where('name', '基础知识')->firstOrFail();

    actingAs($this->admin)
        ->post(route('admin.exam-skill-items.store'), [
            'name' => '近义词',
            'exam_skill_category_id' => $category->id,
            'sort' => 1,
            'grades' => ['四年级', '五年级'],
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $this->assertDatabaseHas('exam_skill_items', [
        'name' => '近义词',
        'exam_skill_category_id' => $category->id,
    ]);

    $item = ExamSkillItem::query()->where('name', '近义词')->firstOrFail();
    expect($item->associatedGrades())->toBe(['四年级', '五年级']);
});

test('skill item grades are optional association and listed on index', function () {
    $category = ExamSkillCategory::create(['name' => '分类甲', 'sort' => 0]);
    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '缩句',
        'sort' => 0,
    ]);
    $item->syncGrades(['六年级']);

    actingAs($this->admin)
        ->get(route('admin.exam-skill-items.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/SkillItems/Index')
            ->has('gradeOptions')
            ->where('items', function ($items) use ($item) {
                $row = collect($items)->firstWhere('id', $item->id);

                return $row !== null
                    && ($row['grades'] ?? []) === ['六年级'];
            })
        );
});

test('admin can update skill item grade associations', function () {
    $category = ExamSkillCategory::create(['name' => '分类乙', 'sort' => 0]);
    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '感叹句',
        'sort' => 0,
    ]);
    $item->syncGrades(['四年级']);

    actingAs($this->admin)
        ->put(route('admin.exam-skill-items.update', $item), [
            'name' => '感叹句',
            'exam_skill_category_id' => $category->id,
            'sort' => 0,
            'grades' => ['五年级', '六年级'],
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect($item->fresh()->load('gradeLinks')->associatedGrades())
        ->toBe(['五年级', '六年级']);
});

test('skill item rejects invalid associated grade', function () {
    $category = ExamSkillCategory::create(['name' => '分类丙', 'sort' => 0]);

    actingAs($this->admin)
        ->post(route('admin.exam-skill-items.store'), [
            'name' => '病句',
            'exam_skill_category_id' => $category->id,
            'grades' => ['大一'],
        ])
        ->assertSessionHasErrors('grades.0');
});

test('cannot delete category that still has skill items', function () {
    $category = ExamSkillCategory::create(['name' => '阅读题型', 'sort' => 0]);
    ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '划分段落',
        'sort' => 0,
    ]);

    actingAs($this->admin)
        ->delete(route('admin.exam-skill-categories.destroy', $category))
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect(session('toast.type'))->toBe('error');

    $this->assertDatabaseHas('exam_skill_categories', ['id' => $category->id]);
});

test('creating skill item rejects duplicate category name', function () {
    $category = ExamSkillCategory::create(['name' => '分类丁', 'sort' => 0]);
    ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '划分段落',
        'sort' => 0,
    ]);

    actingAs($this->admin)
        ->post(route('admin.exam-skill-items.store'), [
            'name' => '划分段落',
            'exam_skill_category_id' => $category->id,
        ])
        ->assertSessionHasErrors('name');
});

test('admin can attach skill items by grade when creating exam', function () {
    $category = ExamSkillCategory::create(['name' => '分类戊', 'sort' => 0]);
    $itemA = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '条目甲', 'sort' => 0]);
    $itemB = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '条目乙', 'sort' => 0]);
    $items = collect([$itemA, $itemB]);

    $response = actingAs($this->admin)
        ->post(route('admin.exams.store'), [
            'name' => '2026秋月考知识点',
            'exam_date' => '2026-11-12',
            'exam_type' => ExamType::Monthly->value,
            'skill_items_by_grade' => [
                [
                    'grade' => '四年级',
                    'skill_item_ids' => $items->pluck('id')->all(),
                ],
            ],
        ])
        ->assertSessionHas('toast');

    $exam = Exam::query()->where('name', '2026秋月考知识点')->firstOrFail();
    $response->assertRedirect(route('admin.exams.show', $exam));

    expect(
        $exam->skillItems()
            ->wherePivot('grade', '四年级')
            ->pluck('exam_skill_items.id')
            ->sort()
            ->values()
            ->all()
    )->toBe($items->pluck('id')->sort()->values()->all());
});

test('exam show includes attached skill items with grade and category', function () {
    $category = ExamSkillCategory::create(['name' => '阅读题型', 'sort' => 0]);
    $exam = Exam::query()->create([
        'name' => '知识点展示考',
        'exam_type' => ExamType::Other,
        'exam_date' => '2026-11-13',
    ]);
    $item = ExamSkillItem::create([
        'exam_skill_category_id' => $category->id,
        'name' => '总结段意',
        'sort' => 0,
    ]);
    $exam->skillItems()->attach($item->id, ['grade' => '五年级']);

    actingAs($this->admin)
        ->get(route('admin.exams.show', $exam))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('exams/Show')
            ->has('skillItems', 1)
            ->where('skillItems.0.name', '总结段意')
            ->where('skillItems.0.category_name', '阅读题型')
            ->where('skillItems.0.grade', '五年级')
        );
});

test('admin can update exam skill item attachments by grade', function () {
    $category = ExamSkillCategory::create(['name' => '分类己', 'sort' => 0]);
    $exam = Exam::query()->create([
        'name' => '知识点更新考',
        'exam_type' => ExamType::Other,
        'exam_date' => '2026-11-14',
    ]);
    $keep = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '缩句', 'sort' => 0]);
    $drop = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '感叹句', 'sort' => 0]);
    $add = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '划分段落', 'sort' => 0]);
    $exam->skillItems()->attach([
        $keep->id => ['grade' => '六年级'],
        $drop->id => ['grade' => '六年级'],
    ]);

    actingAs($this->admin)
        ->put(route('admin.exams.update', $exam), [
            'name' => $exam->name,
            'exam_date' => $exam->exam_date->format('Y-m-d'),
            'exam_type' => $exam->exam_type->value,
            'skill_items_by_grade' => [
                [
                    'grade' => '六年级',
                    'skill_item_ids' => [$keep->id, $add->id],
                ],
            ],
        ])
        ->assertRedirect(route('admin.exams.show', $exam));

    expect(
        $exam->fresh()
            ->skillItems()
            ->wherePivot('grade', '六年级')
            ->pluck('exam_skill_items.id')
            ->sort()
            ->values()
            ->all()
    )->toBe(collect([$keep->id, $add->id])->sort()->values()->all());
});

test('same skill item can attach to multiple grades on one exam', function () {
    $category = ExamSkillCategory::create(['name' => '分类庚', 'sort' => 0]);
    $exam = Exam::query()->create([
        'name' => '多年级知识点',
        'exam_type' => ExamType::Other,
        'exam_date' => '2026-11-19',
    ]);
    $item = ExamSkillItem::create(['exam_skill_category_id' => $category->id, 'name' => '缩句', 'sort' => 0]);

    actingAs($this->admin)
        ->put(route('admin.exams.update', $exam), [
            'name' => $exam->name,
            'exam_date' => $exam->exam_date->format('Y-m-d'),
            'exam_type' => $exam->exam_type->value,
            'skill_items_by_grade' => [
                ['grade' => '四年级', 'skill_item_ids' => [$item->id]],
                ['grade' => '五年级', 'skill_item_ids' => [$item->id]],
            ],
        ])
        ->assertRedirect(route('admin.exams.show', $exam));

    expect(
        $exam->fresh()->skillItems()->where('exam_skill_items.id', $item->id)->count()
    )->toBe(2);
});
