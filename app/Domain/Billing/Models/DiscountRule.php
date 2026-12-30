<?php

namespace App\Domain\Billing\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 折扣规则（矩阵实体 17：目录属性，影响 anchorQuote 报价取数）。
 *
 * @property int $id
 * @property string $name
 * @property string $discount_type
 * @property string $discount_value
 * @property string $tax_base
 * @property string $scope
 * @property int|null $scope_id
 * @property int $max_usage
 * @property int $used_count
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property bool $is_active
 */
class DiscountRule extends Model
{
    protected $fillable = [
        'name',
        'discount_type',
        'discount_value',
        'tax_base',
        'scope',
        'scope_id',
        'max_usage',
        'used_count',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_usage' => 'integer',
            'used_count' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * 生效期内且未达用量上限。
     */
    public function isUsable(CarbonInterface $on): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->start_date !== null && $on->lt($this->start_date)) {
            return false;
        }

        if ($this->end_date !== null && $on->gt($this->end_date)) {
            return false;
        }

        return $this->max_usage === 0 || $this->used_count < $this->max_usage;
    }
}
