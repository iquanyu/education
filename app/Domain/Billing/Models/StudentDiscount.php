<?php

namespace App\Domain\Billing\Models;

use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 学员个人优惠（班级专属优先于学员全局）。
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $course_class_id
 * @property string $discount_type
 * @property string $discount_value
 * @property string|null $discount_note
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property bool $is_active
 */
class StudentDiscount extends Model
{
    protected $fillable = [
        'student_id',
        'course_class_id',
        'discount_type',
        'discount_value',
        'discount_note',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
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
     * 班级（Scheduling 域，可空=学员全局）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class);
    }
}
