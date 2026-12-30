<?php

namespace App\Domain\Enrollment\Models;

use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_class_id
 * @property int $course_id
 * @property int $student_id
 * @property EnrollmentStatus $status
 * @property PaymentStatus $payment_status
 * @property Carbon|null $trial_at
 * @property string|null $trial_source
 * @property Carbon|null $enrolled_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $due_date
 * @property Carbon|null $dropped_at
 * @property string|null $drop_reason
 * @property string|null $remark
 */
class Enrollment extends Model
{
    protected $fillable = [
        'course_class_id',
        'course_id',
        'student_id',
        'status',
        'payment_status',
        'trial_at',
        'trial_source',
        'enrolled_at',
        'confirmed_at',
        'due_date',
        'dropped_at',
        'drop_reason',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'payment_status' => PaymentStatus::class,
            'trial_at' => 'date',
            'enrolled_at' => 'date',
            'confirmed_at' => 'date',
            'due_date' => 'date',
            'dropped_at' => 'date',
        ];
    }

    /**
     * 报名学员（Student 域）。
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
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    /**
     * 操作人（转班/退班留痕，Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
