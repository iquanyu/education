<?php

namespace App\Domain\Directory\Services;

use App\Domain\Directory\Models\Classroom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 教室档案写侧（班级占用保护：course_classes.classroom_id）。
 */
class ClassroomService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Classroom
    {
        return Classroom::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Classroom $classroom, array $data): Classroom
    {
        $classroom->update($data);

        return $classroom;
    }

    /**
     * 删除保护：教室被班级占用则拒绝（老仓行为，含软删班级）。
     */
    public function delete(Classroom $classroom): void
    {
        // 有排课历史的教室拒删（含软删班级——排课历史载体）
        if ($classroom->classes()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'classroom' => '该教室已有班级排课记录，无法删除；可改为置为维修状态',
            ]);
        }

        DB::transaction(fn () => $classroom->delete());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'building' => ['nullable', 'string', 'max:255'],
            'floor' => ['nullable', 'integer', 'min:1'],
            'capacity' => ['nullable', 'integer', 'min:0'],
            'facilities' => ['nullable', 'array'],
            'remark' => ['nullable', 'string'],
            'status' => ['required', 'in:available,in_use,maintenance'],
        ];
    }

    /**
     * 验证字段中文名——教室的 name 是教室名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '教室名称',
            'building' => '楼栋',
            'floor' => '楼层',
            'capacity' => '容纳人数',
            'facilities' => '设施',
            'remark' => '备注',
            'status' => '状态',
        ];
    }
}
