<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 考勤状态变更历史（from_status 为空 = 首次录入）。
 *
 * @property int $id
 * @property int $attendance_record_id
 * @property int $student_id
 * @property int $course_class_id
 * @property CarbonInterface $class_date
 * @property AttendanceStatus|null $from_status
 * @property AttendanceStatus $to_status
 * @property string|null $remark
 * @property int|null $changed_by
 * @property CarbonInterface|null $created_at
 */
class AttendanceRecordHistory extends Model
{
    /** 只写 created_at（迁移 useCurrent），不维护 updated_at */
    public const UPDATED_AT = null;

    protected $fillable = [
        'attendance_record_id',
        'student_id',
        'course_class_id',
        'class_date',
        'from_status',
        'to_status',
        'remark',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'class_date' => 'date',
            'from_status' => AttendanceStatus::class,
            'to_status' => AttendanceStatus::class,
        ];
    }

    /**
     * 所属考勤记录。
     *
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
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
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    /**
     * 操作人（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * 按上课日过滤（半开区间，同 AttendanceRecord::scopeOnDate）。
     *
     * @param  Builder<AttendanceRecordHistory>  $query
     * @return Builder<AttendanceRecordHistory>
     */
    public function scopeOnDate(Builder $query, CarbonInterface $date): Builder
    {
        $start = $date->toImmutable()->startOfDay();

        return $query
            ->where('class_date', '>=', $start)
            ->where('class_date', '<', $start->addDay());
    }
}
