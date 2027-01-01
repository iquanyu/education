<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\DiscountType;
use App\Domain\Billing\Data\TaxBase;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * 优惠规则写侧（字典 CRUD，缴费向导下拉的数据源）。
 *
 * 语义对齐 DiscountService：percent = 八五折收 85%（1-99）；
 * fixed = 固定减免元；税基双轨（挂牌/应收）；范围 global/course/class。
 */
class DiscountRuleService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rules = DiscountRule::query()->orderByDesc('id')->get();

        $courseNames = Course::query()->pluck('name', 'id');
        $classNames = CourseClass::query()->pluck('name', 'id');

        $rows = $rules->map(function (DiscountRule $rule) use ($courseNames, $classNames): array {
            return [
                'id' => (int) $rule->id,
                'name' => $rule->name,
                'discount_type' => $rule->discount_type,
                'discount_type_label' => DiscountType::from($rule->discount_type)->label(),
                'discount_value' => (float) $rule->discount_value,
                'tax_base' => $rule->tax_base,
                'tax_base_label' => TaxBase::from($rule->tax_base)->label(),
                'scope' => $rule->scope,
                'scope_id' => $rule->scope_id !== null ? (int) $rule->scope_id : null,
                'scope_label' => $this->scopeLabel($rule, $courseNames, $classNames),
                'max_usage' => (int) $rule->max_usage,
                'used_count' => (int) $rule->used_count,
                'start_date' => $rule->start_date?->toDateString(),
                'end_date' => $rule->end_date?->toDateString(),
                'is_active' => (bool) $rule->is_active,
            ];
        })->all();

        return array_values($rows);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function store(array $validated): DiscountRule
    {
        $validated['name'] = $this->assertNameUnique(trim((string) $validated['name']));

        return DiscountRule::query()->create($this->normalize($validated));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function update(DiscountRule $rule, array $validated): DiscountRule
    {
        $validated['name'] = $this->assertNameUnique(trim((string) $validated['name']), $rule->id);

        $rule->update($this->normalize($validated));

        return $rule->fresh() ?? $rule;
    }

    public function destroy(DiscountRule $rule): void
    {
        // 已用规则保留缴费单 discount_rule_id 引用，物理删除会孤儿化历史单据——只允许停用
        if ((int) $rule->used_count > 0) {
            throw ValidationException::withMessages([
                'name' => "该规则已被 {$rule->used_count} 笔缴费使用，不能删除，只能停用",
            ]);
        }

        $rule->delete();
    }

    protected function assertNameUnique(string $name, ?int $ignoreId = null): string
    {
        if ($name === '') {
            throw ValidationException::withMessages(['name' => '规则名称不能为空']);
        }

        if (mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => '规则名称不能超过 100 字']);
        }

        $exists = DiscountRule::query()->where('name', $name)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => '该规则名称已存在']);
        }

        return $name;
    }

    /**
     * 校验后的载荷规整：范围解析 scope_id + 日期区间 + percent 值域。
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function normalize(array $validated): array
    {
        $scope = (string) $validated['scope'];

        if (! in_array($scope, ['global', 'course', 'class'], true)) {
            throw ValidationException::withMessages(['scope' => '适用范围不合法']);
        }

        $scopeId = null;

        if ($scope !== 'global') {
            $scopeId = (int) ($validated['scope_id'] ?? 0);

            if ($scopeId <= 0) {
                throw ValidationException::withMessages(['scope_id' => '请选择范围指向的课程或班级']);
            }

            $exists = $scope === 'course'
                ? Course::query()->whereKey($scopeId)->exists()
                : CourseClass::query()->whereKey($scopeId)->exists();

            if (! $exists) {
                throw ValidationException::withMessages(['scope_id' => '范围指向的课程或班级不存在']);
            }
        }

        $type = (string) $validated['discount_type'];
        $value = (float) $validated['discount_value'];

        if ($type === DiscountType::Percent->value && ($value < 1 || $value > 99)) {
            throw ValidationException::withMessages(['discount_value' => '折扣须在 1-99 之间（85 = 八五折，收 85%）']);
        }

        if ($value < 0) {
            throw ValidationException::withMessages(['discount_value' => '优惠值不能为负']);
        }

        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;

        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => '结束日期不能早于开始日期']);
        }

        return [
            'name' => $validated['name'],
            'discount_type' => $type,
            'discount_value' => $value,
            'tax_base' => (string) $validated['tax_base'],
            'scope' => $scope,
            'scope_id' => $scopeId,
            'max_usage' => max(0, (int) ($validated['max_usage'] ?? 0)),
            'used_count' => 0,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }

    /**
     * @param  Collection<int, string>  $courseNames
     * @param  Collection<int, string>  $classNames
     */
    protected function scopeLabel(DiscountRule $rule, $courseNames, $classNames): string
    {
        $label = match ($rule->scope) {
            'global' => '全场通用',
            'course' => '课程：'.($courseNames[$rule->scope_id] ?? "##{$rule->scope_id}"),
            'class' => '班级：'.($classNames[$rule->scope_id] ?? "##{$rule->scope_id}"),
            default => $rule->scope,
        };

        return $label;
    }
}
