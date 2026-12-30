<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 考勤记录（矩阵实体 10：出勤事实采集，改动走 histories 留痕）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_class_id
 * @property CarbonInterface $class_date
 * @property AttendanceStatus $status
 * @property string|null $check_in_time
 * @property string|null $remark
 */
class AttendanceRecord extends Model
{
    protected $fillable = [
        'student_id',
        'course_class_id',
        'class_date',
        'status',
        'check_in_time',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'class_date' => 'date',
            'status' => AttendanceStatus::class,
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
     * 所属班级（Scheduling 域）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    /**
     * 状态变更历史（改签留痕）。
     *
     * @return HasMany<AttendanceRecordHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(AttendanceRecordHistory::class);
    }

    /**
     * 按上课日过滤（半开区间：date cast 存库带时间部分，字符串等值匹配不可靠；
     * 老仓 AttendanceRecordWriter::whereOnDate 同款，保索引可用 + SQLite 兼容）。
     *
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
     */
    public function scopeOnDate(Builder $query, CarbonInterface $date): Builder
    {
        // toImmutable 生成独立实例：可变 Carbon 的 startOfDay/addDay 是原地修改，
        // 两个边界若共享同一对象会被第二次修改污染（老仓半开区间的隐形坑）
        $start = $date->toImmutable()->startOfDay();

        return $query
            ->where('class_date', '>=', $start)
            ->where('class_date', '<', $start->addDay());
    }
}
