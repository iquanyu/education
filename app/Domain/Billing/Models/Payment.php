<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * 缴费单（矩阵实体 7：交易事实，billing_mode 落库不可变）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_class_id
 * @property int $course_id
 * @property int $package_lessons
 * @property int $lessons_purchased
 * @property int $lessons_credited
 * @property string $unit_price
 * @property string $original_amount
 * @property int|null $discount_rule_id
 * @property string $discount_type
 * @property string $discount_value
 * @property string $discount_amount
 * @property string $final_amount
 * @property string|null $refunded_amount
 * @property PaymentMethod $payment_method
 * @property string|null $transaction_no
 * @property Carbon $payment_date
 * @property Carbon|null $due_date
 * @property PaymentStatus $status
 * @property BillingMode $billing_mode
 */
class Payment extends Model
{
    protected $fillable = [
        'student_id',
        'course_class_id',
        'course_id',
        'package_lessons',
        'lessons_purchased',
        'lessons_credited',
        'unit_price',
        'original_amount',
        'discount_rule_id',
        'discount_type',
        'discount_value',
        'discount_amount',
        'final_amount',
        'refunded_amount',
        'payment_method',
        'transaction_no',
        'payment_date',
        'due_date',
        'status',
        'billing_mode',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'package_lessons' => 'integer',
            'lessons_purchased' => 'integer',
            'lessons_credited' => 'integer',
            'unit_price' => 'decimal:2',
            'original_amount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'payment_date' => 'date',
            'due_date' => 'date',
            'status' => PaymentStatus::class,
            'billing_mode' => BillingMode::class,
            'payment_method' => PaymentMethod::class,
        ];
    }

    /**
     * 学员（Student 域）。
     *
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * 所属班级（Scheduling 域）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class);
    }

    /**
     * 折扣规则（Billing 域）。
     *
     * @return BelongsTo<DiscountRule, $this>
     */
    public function discountRule(): BelongsTo
    {
        return $this->belongsTo(DiscountRule::class);
    }

    /**
     * 退费凭证。
     *
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    /**
     * @return HasOne<PaymentRefund, $this>
     */
    public function latestRefund(): HasOne
    {
        return $this->hasOne(PaymentRefund::class)->latestOfMany();
    }

    /**
     * 收银员（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
