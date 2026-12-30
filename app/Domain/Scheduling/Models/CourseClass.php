<?php

namespace App\Domain\Scheduling\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Data\ClassStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 班级（排课交付单元）。
 *
 * @property int $id
 * @property int $course_id
 * @property int|null $teacher_id
 * @property string $name
 * @property int|null $classroom_id
 * @property string $start_time
 * @property string $end_time
 * @property int $max_students
 * @property array<int, string> $class_dates
 * @property array<int, string>|null $excluded_dates
 * @property ClassStatus $status
 */
class CourseClass extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'course_id',
        'teacher_id',
        'name',
        'classroom_id',
        'start_time',
        'end_time',
        'max_students',
        'class_dates',
        'excluded_dates',
        'status',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'class_dates' => 'array',
            'excluded_dates' => 'array',
            'status' => ClassStatus::class,
        ];
    }

    /**
     * 所属课程（Catalog 域）。
     *
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * 授课教师（Faculty 域）。
     *
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * 上课教室（Directory 域）。
     *
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
