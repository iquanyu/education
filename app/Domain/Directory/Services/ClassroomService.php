<?php

namespace App\Domain\Directory\Services;

use App\Domain\Directory\Models\Classroom;
use Illuminate\Support\Facades\DB;

/**
 * 教室档案写侧（班级占用保护 Phase 2 接线：course_classes.classroom_id）。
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
        // Phase 2 班级落地后补：$classroom->classes()->withTrashed()->exists()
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
}
