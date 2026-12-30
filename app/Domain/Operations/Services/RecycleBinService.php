<?php

namespace App\Domain\Operations\Services;

use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * 回收站（老仓 RecycleBinService 移植）：7 个 SoftDeletes 模型统一
 * 已删列表 + 恢复（写操作日志）。
 *
 * 类型安全口径：SoftDeletes trait 的 onlyTrashed/restore 是 trait 静态/
 * 实例方法，class-string 泛型不可达——改走 Model 通用 API + 原生
 * deleted_at 判定（软删作用域语义等价）。
 */
class RecycleBinService
{
    /**
     * @return array<string, array{label: string, model: class-string<Model>}>
     */
    public function types(): array
    {
        return [
            'students' => ['label' => '学员', 'model' => Student::class],
            'teachers' => ['label' => '教师', 'model' => Teacher::class],
            'classes' => ['label' => '班级', 'model' => CourseClass::class],
            'courses' => ['label' => '课程', 'model' => Course::class],
            'schools' => ['label' => '学校', 'model' => School::class],
            'communities' => ['label' => '小区', 'model' => Community::class],
            'classrooms' => ['label' => '教室', 'model' => Classroom::class],
        ];
    }

    /**
     * @return list<array{type: string, type_label: string, id: int, name: string, subtitle: string|null, deleted_at: string}>
     */
    public function list(?string $type = null, int $limit = 100): array
    {
        $types = $this->types();

        if ($type !== null && $type !== '' && $type !== 'all') {
            if (! array_key_exists($type, $types)) {
                throw ValidationException::withMessages([
                    'type' => '不支持的回收站类型',
                ]);
            }
            $types = [$type => $types[$type]];
        }

        /** @var Collection<int, array{type: string, type_label: string, id: int, name: string, subtitle: string|null, deleted_at: string, deleted_at_raw: string}> $rows */
        $rows = collect();

        foreach ($types as $typeKey => $meta) {
            $items = $this->trashedQuery($meta['model'])
                ->orderByDesc('deleted_at')
                ->limit($limit)
                ->get();

            foreach ($items as $item) {
                $rows->push([
                    'type' => $typeKey,
                    'type_label' => $meta['label'],
                    'id' => (int) $item->getKey(),
                    'name' => $this->displayName($item),
                    'subtitle' => $this->subtitle($item),
                    'deleted_at' => $item->deleted_at?->format('Y-m-d H:i') ?? '',
                    'deleted_at_raw' => $item->deleted_at?->toISOString() ?? '',
                ]);
            }
        }

        $items = $rows
            ->sortByDesc('deleted_at_raw')
            ->take($limit)
            ->map(fn (array $row) => [
                'type' => $row['type'],
                'type_label' => $row['type_label'],
                'id' => $row['id'],
                'name' => $row['name'],
                'subtitle' => $row['subtitle'],
                'deleted_at' => $row['deleted_at'],
            ])
            ->values();

        return array_values($items->all());
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $counts = ['all' => 0];

        foreach ($this->types() as $typeKey => $meta) {
            $count = $this->trashedQuery($meta['model'])->count();
            $counts[$typeKey] = $count;
            $counts['all'] += $count;
        }

        return $counts;
    }

    public function restore(string $type, int $id): Model
    {
        $types = $this->types();
        if (! array_key_exists($type, $types)) {
            throw ValidationException::withMessages([
                'type' => '不支持的回收站类型',
            ]);
        }

        $modelClass = $types[$type]['model'];

        $item = $this->trashedQuery($modelClass)->find($id);

        if ($item === null) {
            throw ValidationException::withMessages([
                'id' => '回收站中找不到该记录，可能已被恢复',
            ]);
        }

        $deletedAt = $item->getAttribute('deleted_at')?->toDateTimeString();
        $name = $this->displayName($item);

        // 原生恢复：置空 deleted_at（与 SoftDeletes::restore 语义等价）
        $item->setAttribute('deleted_at', null)->save();

        OperationLogService::logUpdate(
            $this->moduleFor($type),
            "从回收站恢复{$types[$type]['label']}【{$name}】",
            $item,
            ['deleted_at' => $deletedAt],
            ['deleted_at' => null],
        );

        return $item;
    }

    /**
     * 软删行查询（绕过 trait 静态方法的类型不可达：Model 通用 API + 原生 deleted_at）。
     *
     * @param  class-string<Model>  $modelClass
     * @return Builder<Model>
     */
    protected function trashedQuery(string $modelClass): Builder
    {
        return $modelClass::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull('deleted_at');
    }

    protected function displayName(Model $item): string
    {
        return (string) ($item->getAttribute('name') ?? '#'.$item->getKey());
    }

    protected function subtitle(Model $item): ?string
    {
        $parentPhone = $item->getAttribute('parent_phone');
        if ($parentPhone !== null && $parentPhone !== '') {
            return '家长电话 '.$parentPhone;
        }

        return match ($item::class) {
            CourseClass::class, Course::class => 'ID '.$item->getKey(),
            default => null,
        };
    }

    protected function moduleFor(string $type): string
    {
        return match ($type) {
            'students' => OperationLog::MODULE_STUDENT,
            'teachers' => OperationLog::MODULE_TEACHER,
            'classes' => OperationLog::MODULE_CLASS,
            'courses' => OperationLog::MODULE_COURSE,
            'schools' => OperationLog::MODULE_SCHOOL,
            'communities' => OperationLog::MODULE_COMMUNITY,
            'classrooms' => OperationLog::MODULE_CLASSROOM,
            default => OperationLog::MODULE_STUDENT,
        };
    }
}
