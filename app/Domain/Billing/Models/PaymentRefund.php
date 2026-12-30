<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\RefundSourceType;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 退费凭证（payment_id 可空——结课余额退款是独立凭证，不伪造原单）。
 *
 * @property int $id
 * @property string $voucher_no
 * @property int|null $payment_id
 * @property RefundSourceType $source_type
 * @property int $student_id
 * @property int $course_class_id
 * @property int $course_id
 * @property string $amount
 * @property int $refundable_lessons
 * @property int $consumed_lessons
 * @property PaymentMethod $refund_method
 * @property Carbon $refund_date
 * @property bool $remove_from_class
 */
class PaymentRefund extends Model
{
    protected $fillable = [
        'voucher_no',
        'payment_id',
        'source_type',
        'course_finish_balance_id',
        'student_id',
        'course_class_id',
        'course_id',
        'amount',
        'refundable_lessons',
        'consumed_lessons',
        'refund_method',
        'refund_date',
        'remove_from_class',
        'remark',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refundable_lessons' => 'integer',
            'consumed_lessons' => 'integer',
            'refund_method' => PaymentMethod::class,
            'refund_date' => 'date',
            'source_type' => RefundSourceType::class,
            'remove_from_class' => 'boolean',
        ];
    }

    /**
     * 凭证号（RF + 8 位，按自增 id 回写生成）。
     */
    public static function makeVoucherNo(int $id): string
    {
        return 'RF'.str_pad((string) $id, 8, '0', STR_PAD_LEFT);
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
     * 源缴费单（可空：结课余额退款）。
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * 操作人（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
