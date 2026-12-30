<?php

namespace App\Domain\Scheduling\Models;

use App\Domain\Faculty\Models\Teacher;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 代课（按 (class, date) 覆盖「当天实际授课人」；不改考勤表与班级 teacher_id）。
 *
 * 教师课时统计按此归属代课教师（TeacherHoursService，已拍板推后另行排期）；
 * 站内通知是 Phase 6 Communication 预留点。
 *
 * @property int $id
 * @property int $course_class_id
 * @property CarbonInterface $class_date
 * @property int $original_teacher_id
 * @property int $substitute_teacher_id
 * @property int|null $created_by
 * @property string|null $note
 */
class ClassSubstitution extends Model
{
    protected $fillable = [
        'course_class_id',
        'class_date',
        'original_teacher_id',
        'substitute_teacher_id',
        'created_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'class_date' => 'date',
        ];
    }

    /**
     * 所属班级。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class);
    }

    /**
     * 原任课教师（Faculty 域）。
     *
     * @return BelongsTo<Teacher, $this>
     */
    public function originalTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'original_teacher_id');
    }

    /**
     * 代课教师（Faculty 域）。
     *
     * @return BelongsTo<Teacher, $this>
     */
    public function substituteTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'substitute_teacher_id');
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

    /**
     * 按上课日过滤（半开区间；date cast 存库带时间部分，字符串等值匹配不可靠，
     * 同 AttendanceRecord::scopeOnDate）。
     *
     * @param  Builder<ClassSubstitution>  $query
     * @return Builder<ClassSubstitution>
     */
    public function scopeOnDate(Builder $query, string $date): Builder
    {
        // toImmutable 防可变 Carbon 原地修改污染边界（同 AttendanceRecord::scopeOnDate）
        $start = Carbon::parse($date)->toImmutable()->startOfDay();

        return $query
            ->where('class_date', '>=', $start)
            ->where('class_date', '<', $start->addDay());
    }
}
