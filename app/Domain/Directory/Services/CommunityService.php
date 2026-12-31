<?php

namespace App\Domain\Directory\Services;

use App\Domain\Directory\Models\Community;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 小区档案写侧。
 */
class CommunityService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Community
    {
        return Community::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Community $community, array $data): Community
    {
        $community->update($data);

        return $community;
    }

    /**
     * 删除保护：小区下有学员则拒绝。
     */
    public function delete(Community $community): void
    {
        if ($community->students()->exists()) {
            throw ValidationException::withMessages([
                'community' => "该小区下有 {$community->students()->count()} 名学员，无法删除",
            ]);
        }

        DB::transaction(fn () => $community->delete());
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('communities', 'name')->ignore($ignoreId)],
            'address' => ['nullable', 'string', 'max:500'],
            'remark' => ['nullable', 'string'],
        ];
    }

    /**
     * 验证字段中文名——小区的 name 是小区名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '小区名称',
            'address' => '地址',
            'remark' => '备注',
        ];
    }
}
