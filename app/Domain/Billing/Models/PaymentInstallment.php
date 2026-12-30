<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 月缴分期（上一个月收一个月；金额由 quoteMonth 唯一月结算法重算）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_class_id
 * @property int $course_id
 * @property int|null $payment_id
 * @property int $installment_no
 * @property int $installment_count
 * @property int $package_lessons
 * @property int $lessons_credited
 * @property string $unit_price
 * @property string $amount
 * @property string $total_amount
 * @property Carbon $due_date
 * @property InstallmentStatus $status
 * @property Carbon|null $paid_at
 * @property Carbon|null $plan_opened_at
 * @property Carbon|null $cancelled_at
 * @property string|null $note
 */
class PaymentInstallment extends Model
{
    protected $fillable = [
        'student_id',
        'course_class_id',
        'course_id',
        'payment_id',
        'installment_no',
        'installment_count',
        'package_lessons',
        'lessons_credited',
        'unit_price',
        'amount',
        'total_amount',
        'due_date',
        'status',
        'paid_at',
        'plan_opened_at',
        'cancelled_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'installment_count' => 'integer',
            'package_lessons' => 'integer',
            'lessons_credited' => 'integer',
            'unit_price' => 'decimal:2',
            'amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'due_date' => 'date',
            'status' => InstallmentStatus::class,
            'paid_at' => 'datetime',
            'plan_opened_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * 计划是否仍开放（待收/逾期且未取消）。
     */
    public function isOpen(): bool
    {
        return $this->status->isOpen();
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
     * 实收缴费单（Billing 域）。
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
