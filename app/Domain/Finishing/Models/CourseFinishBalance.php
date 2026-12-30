<?php

namespace App\Domain\Finishing\Models;

use App\Domain\Billing\Models\PaymentRefund;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 结课剩余权益（course 课程结课 / class 班级结课两级；处置动作只接受 pending）。
 *
 * @property int $id
 * @property int $report_id
 * @property int $course_id
 * @property int $student_id
 * @property int $class_id
 * @property int $lessons
 * @property int $cash_lessons
 * @property int $noncash_lessons
 * @property string $cash_amount
 * @property array<int, array<string, mixed>> $source_snapshot
 * @property string $status
 * @property string $level
 * @property int|null $target_course_id
 * @property int|null $target_class_id
 * @property int|null $refund_id
 * @property Carbon|null $handled_at
 */
class CourseFinishBalance extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_VOID = 'void';

    public const LEVEL_COURSE = 'course';

    public const LEVEL_CLASS = 'class';

    protected $fillable = [
        'report_id',
        'course_id',
        'student_id',
        'class_id',
        'lessons',
        'cash_lessons',
        'noncash_lessons',
        'cash_amount',
        'source_snapshot',
        'status',
        'level',
        'target_course_id',
        'target_class_id',
        'refund_id',
        'handled_at',
        'handled_by',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'cash_amount' => 'decimal:2',
            'handled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CourseFinishReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(CourseFinishReport::class, 'report_id');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<CourseClass, $this> */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** @return BelongsTo<CourseClass, $this> */
    public function targetClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'target_class_id');
    }

    /** @return BelongsTo<PaymentRefund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(PaymentRefund::class, 'refund_id');
    }
}
