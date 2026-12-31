<?php

namespace App\Domain\Scheduling\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Scheduling\Data\ClassStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 班级（排课交付单元）。
 *
 * @property int $id
 * @property int $course_id
 * @property-read int|null $active_enrollment_count withCount 魔术列（教师详情页一次取齐，避免每班一条 COUNT）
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

    /**
     * 班级报名记录（Enrollment 域；删除保护依赖此关系）。
     *
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'course_class_id');
    }

    /**
     * 停课区间记录（多次停复课各自留痕；SuspendClass/ResumeClass 是唯一写入口）。
     *
     * @return HasMany<CourseClassSuspension, $this>
     */
    public function suspensions(): HasMany
    {
        return $this->hasMany(CourseClassSuspension::class);
    }

    /**
     * 班级结课报告（Finishing 域；单班结课一份，class_id 指向本班）。
     *
     * @return HasOne<CourseFinishReport, $this>
     */
    public function finishReport(): HasOne
    {
        return $this->hasOne(CourseFinishReport::class, 'class_id');
    }

    /**
     * 当前开放停课区间（停课中才有，至多一条）。
     *
     * @return HasMany<CourseClassSuspension, $this>
     */
    public function openSuspension(): HasMany
    {
        return $this->suspensions()->open();
    }

    /**
     * 在读报名数（容量校验用）。
     */
    public function activeEnrollmentCount(): int
    {
        return (int) $this->enrollments()
            ->where('status', EnrollmentStatus::Active)
            ->count();
    }
}
