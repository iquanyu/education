<?php

namespace App\Domain\Directory\Services;

use App\Domain\Directory\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 学校档案写侧（老仓 SchoolController 写逻辑收编，操作日志 Phase 6 接线）。
 */
class SchoolService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): School
    {
        $school = School::create($data);

        return $school;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(School $school, array $data): School
    {
        $school->update($data);

        return $school;
    }

    /**
     * 删除保护：学校下有学员则拒绝（老仓行为）。
     */
    public function delete(School $school): void
    {
        if ($school->students()->exists()) {
            throw ValidationException::withMessages([
                'school' => "该学校下有 {$school->students()->count()} 名学员，无法删除",
            ]);
        }

        DB::transaction(fn () => $school->delete());
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('schools', 'name')->ignore($ignoreId)],
            'district' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'type' => ['required', 'in:kindergarten,primary,middle,high'],
            'remark' => ['nullable', 'string'],
        ];
    }

    /**
     * 验证字段中文名——学校的 name 是学校名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '学校名称',
            'district' => '所属区域',
            'address' => '地址',
            'type' => '学校类型',
            'remark' => '备注',
        ];
    }
}
