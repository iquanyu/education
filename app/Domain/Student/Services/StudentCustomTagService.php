<?php

namespace App\Domain\Student\Services;

use App\Domain\Student\Models\Student;
use App\Domain\Student\Models\StudentCustomTag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 学员自定义标签写侧（字典 CRUD + 学员打标）。
 */
class StudentCustomTagService
{
    /**
     * @return list<array{id: int, name: string, students_count: int}>
     */
    public function listWithCounts(): array
    {
        $rows = StudentCustomTag::query()
            ->withCount('students')
            ->orderBy('id')
            ->get()
            ->map(fn (StudentCustomTag $tag): array => [
                'id' => (int) $tag->id,
                'name' => $tag->name,
                'students_count' => $tag->students_count,
            ])
            ->all();

        return array_values($rows);
    }

    public function store(string $name): StudentCustomTag
    {
        $name = trim($name);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => '标签名称不能为空']);
        }

        if (mb_strlen($name) > 32) {
            throw ValidationException::withMessages(['name' => '标签名称不能超过 32 字']);
        }

        if (StudentCustomTag::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => '该标签已存在']);
        }

        return StudentCustomTag::query()->create(['name' => $name]);
    }

    public function update(StudentCustomTag $tag, string $name): StudentCustomTag
    {
        $name = trim($name);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => '标签名称不能为空']);
        }

        if (mb_strlen($name) > 32) {
            throw ValidationException::withMessages(['name' => '标签名称不能超过 32 字']);
        }

        if (StudentCustomTag::query()->where('name', $name)->whereKeyNot($tag->id)->exists()) {
            throw ValidationException::withMessages(['name' => '该标签已存在']);
        }

        $tag->update(['name' => $name]);

        return $tag->fresh() ?? $tag;
    }

    public function destroy(StudentCustomTag $tag): void
    {
        // 关联分配随外键级联移除
        $tag->delete();
    }

    /**
     * 同步学员的自定义标签（全量覆盖：表单提交的 id 列表）。
     *
     * @param  list<int>  $tagIds
     */
    public function syncForStudent(Student $student, array $tagIds): void
    {
        $validIds = StudentCustomTag::query()
            ->whereIn('id', $tagIds)
            ->pluck('id')
            ->all();

        $student->customTags()->sync($validIds);
    }

    /**
     * 批量取学员标签（列表展示，避免逐学员 N+1）。
     *
     * @param  list<int>  $studentIds
     * @return array<int, list<array{id: int, name: string}>> key = student_id
     */
    public function namesForStudents(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $rows = DB::table('student_student_tag')
            ->join('student_tags', 'student_tags.id', '=', 'student_student_tag.student_tag_id')
            ->whereIn('student_student_tag.student_id', $studentIds)
            ->orderBy('student_tags.id')
            ->get(['student_student_tag.student_id', 'student_tags.id as tag_id', 'student_tags.name']);

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row->student_id][] = ['id' => (int) $row->tag_id, 'name' => $row->name];
        }

        return $map;
    }
}
