<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\DiscountType;
use App\Domain\Billing\Data\TaxBase;
use App\Domain\Billing\Models\DiscountRule;
use App\Domain\Billing\Models\StudentDiscount;
use App\Domain\Scheduling\Models\CourseClass;
use App\Support\Money;

/**
 * 折扣服务（老仓 DiscountService 移植）。
 *
 * 学员个人优惠压倒公共规则；税基双轨（挂牌 list_price / 应收 receivable）；
 * 百分比语义：discount_value=85 表示八五折（收 85%）；fixed 封顶不超基数。
 */
class DiscountService
{
    /**
     * 可用公共规则试算（缴费页优惠下拉）。
     *
     * @return list<array<string, mixed>>
     */
    public function applicableDiscounts(float $originalAmount, CourseClass $courseClass, ?float $listAmount = null): array
    {
        $discounts = DiscountRule::query()
            ->where('is_active', true)
            ->where(function ($query) use ($courseClass) {
                $query->where('scope', 'global')
                    ->orWhere(function ($q) use ($courseClass) {
                        $q->where('scope', 'course')->where('scope_id', $courseClass->course_id);
                    })
                    ->orWhere(function ($q) use ($courseClass) {
                        $q->where('scope', 'class')->where('scope_id', $courseClass->id);
                    });
            })
            ->orderByDesc('created_at')
            ->get();

        $result = [];

        foreach ($discounts as $discount) {
            if (! $discount->isUsable(today())) {
                continue;
            }

            $taxBase = (string) $discount->tax_base;
            $taxBaseAmount = $this->resolveTaxBaseAmount($taxBase, $originalAmount, $listAmount);
            $computed = $this->computeAmount($taxBaseAmount, $discount->discount_type, (float) $discount->discount_value);

            $result[] = [
                'id' => $discount->id,
                'name' => $discount->name,
                'type' => $discount->discount_type,
                'value' => (float) $discount->discount_value,
                'tax_base' => $taxBase,
                'label' => self::describe($discount->discount_type, (float) $discount->discount_value),
                'original_amount' => $computed['original_amount'],
                'discount_amount' => $computed['discount_amount'],
                'final_amount' => $computed['final_amount'],
            ];
        }

        return $result;
    }

    /**
     * 优惠口述（老仓 discount_label：减免X元 / X折优惠）。
     */
    public static function describe(string $discountType, float $value): string
    {
        if ($discountType === DiscountType::Percent->value) {
            return ($value / 10).'折优惠';
        }

        return "减免{$value}元";
    }

    /**
     * 按规则计算折扣（老仓 calculate）。
     *
     * @return array{original_amount: float, discount_type: string, discount_value: float|null, discount_amount: float, final_amount: float, discount_rule_id: int|null, tax_base: string}
     */
    public function calculate(float $originalAmount, int $discountRuleId, CourseClass $courseClass, ?float $listAmount = null): array
    {
        $discount = DiscountRule::query()->find($discountRuleId);

        if ($discount === null || ! $discount->isUsable(today()) || ! $this->appliesToClass($discount, $courseClass)) {
            return $this->noDiscount($originalAmount);
        }

        $taxBase = (string) $discount->tax_base;
        $taxBaseAmount = $this->resolveTaxBaseAmount($taxBase, $originalAmount, $listAmount);
        $computed = $this->computeAmount($taxBaseAmount, $discount->discount_type, (float) $discount->discount_value);

        return [
            'original_amount' => $computed['original_amount'],
            'discount_type' => $discount->discount_type,
            'discount_value' => (float) $discount->discount_value,
            'discount_amount' => $computed['discount_amount'],
            'final_amount' => $computed['final_amount'],
            'discount_rule_id' => $discount->id,
            'tax_base' => $taxBase,
        ];
    }

    /**
     * 学员个人优惠（班级专属优先于学员全局）。
     */
    public function findActiveStudentDiscount(int $studentId, int $courseClassId): ?StudentDiscount
    {
        return StudentDiscount::query()
            ->where('is_active', true)
            ->where('student_id', $studentId)
            ->where(function ($query) use ($courseClassId) {
                $query->where('course_class_id', $courseClassId)->orWhereNull('course_class_id');
            })
            ->where('discount_type', '!=', DiscountType::None->value)
            ->orderByRaw('course_class_id is null')
            ->first();
    }

    /**
     * 按学员个人优惠计算（压倒公共规则）。
     *
     * 个人优惠是整期谈定的价（2027-01-01 拍板）：优惠价 = 课程总价按折扣
     * 或减免换算，本次应付 = min(本次应收, 优惠价)——按原价累计、封顶优惠
     * 价；不足封顶按实际应收收。listAmount 缺失时退化为按应收打折。
     *
     * @return array{original_amount: float, discount_type: string, discount_value: float|null, discount_amount: float, final_amount: float, discount_rule_id: null, student_discount_id: int, discount_note: string|null, tax_base: string}
     */
    public function calculateFromStudentDiscount(float $originalAmount, StudentDiscount $discount, ?float $listAmount = null): array
    {
        $receivable = Money::round($originalAmount);
        $list = $listAmount !== null ? Money::round($listAmount) : null;

        if ($list !== null && $list > 0) {
            // 优惠后的整期总价：percent = 总价 × 折率；fixed = 总价 − 减免（下限 0）
            $discountedTotal = $discount->discount_type === DiscountType::Percent->value
                ? Money::subtract($list, Money::percentOffAmount($list, (float) $discount->discount_value))
                : Money::subtract($list, Money::min((float) $discount->discount_value, $list));

            $finalAmount = Money::min($receivable, max(0.0, $discountedTotal));
            $discountAmount = Money::subtract($receivable, $finalAmount);
        } else {
            // 无整包价（老数据兜底）：按本次应收基数直接打折/减免
            $computed = $this->computeAmount($receivable, $discount->discount_type, (float) $discount->discount_value);
            $finalAmount = $computed['final_amount'];
            $discountAmount = $computed['discount_amount'];
        }

        return [
            'original_amount' => $receivable,
            'discount_type' => $discount->discount_type,
            'discount_value' => (float) $discount->discount_value,
            'discount_amount' => Money::round($discountAmount),
            'final_amount' => Money::round($finalAmount),
            'discount_rule_id' => null,
            'student_discount_id' => $discount->id,
            'discount_note' => $discount->discount_note,
            'tax_base' => TaxBase::Receivable->value,
        ];
    }

    public function appliesToClass(DiscountRule $discount, CourseClass $courseClass): bool
    {
        return match ($discount->scope) {
            'global' => true,
            'course' => (int) $discount->scope_id === (int) $courseClass->course_id,
            'class' => (int) $discount->scope_id === (int) $courseClass->id,
            default => false,
        };
    }

    /**
     * @return array{original_amount: float, discount_amount: float, final_amount: float}
     */
    public function computeAmount(float $originalAmount, string $discountType, float $discountValue): array
    {
        $discountAmount = 0.0;
        $finalAmount = Money::round($originalAmount);

        if ($discountType === DiscountType::Fixed->value) {
            $discountAmount = Money::min($discountValue, $originalAmount);
            $finalAmount = Money::subtract($originalAmount, $discountAmount);
        } elseif ($discountType === DiscountType::Percent->value) {
            $discountAmount = Money::percentOffAmount($originalAmount, $discountValue);
            $finalAmount = Money::subtract($originalAmount, $discountAmount);
        }

        return [
            'original_amount' => Money::round($originalAmount),
            'discount_amount' => Money::round($discountAmount),
            'final_amount' => Money::round($finalAmount),
        ];
    }

    protected function resolveTaxBaseAmount(string $taxBase, float $receivableAmount, ?float $listAmount): float
    {
        if ($taxBase === TaxBase::ListPrice->value && $listAmount !== null) {
            return Money::round($listAmount);
        }

        return Money::round($receivableAmount);
    }

    /**
     * @return array{original_amount: float, discount_type: string, discount_value: null, discount_amount: float, final_amount: float, discount_rule_id: null, tax_base: string}
     */
    protected function noDiscount(float $originalAmount): array
    {
        return [
            'original_amount' => Money::round($originalAmount),
            'discount_type' => DiscountType::None->value,
            'discount_value' => null,
            'discount_amount' => 0,
            'final_amount' => Money::round($originalAmount),
            'discount_rule_id' => null,
            'tax_base' => TaxBase::Receivable->value,
        ];
    }
}
