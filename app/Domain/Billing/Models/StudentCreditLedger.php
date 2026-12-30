<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Data\LedgerType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 课次流水（事实侧；一切变动必经 applyDelta，唯一例外是等价锁定的冲正实现）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_id
 * @property int|null $course_class_id
 * @property int|null $payment_id
 * @property int|null $attendance_id
 * @property LedgerType $type
 * @property int $lessons_delta 可负
 * @property string|null $remark
 * @property Carbon|null $expires_at
 * @property int|null $source_ledger_id
 */
class StudentCreditLedger extends Model
{
    protected $fillable = [
        'student_id',
        'course_id',
        'course_class_id',
        'payment_id',
        'attendance_id',
        'type',
        'lessons_delta',
        'remark',
        'expires_at',
        'source_ledger_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'lessons_delta' => 'integer',
            'expires_at' => 'date',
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
     * 课程（Catalog 域）。
     *
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * 关联班级（Scheduling 域）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    /**
     * 关联缴费单（lot 现金来源判定）。
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * 来源流水（冲正指向原 opening / 过期指向来源 lot）。
     *
     * @return BelongsTo<StudentCreditLedger, $this>
     */
    public function sourceLedger(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_ledger_id');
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
