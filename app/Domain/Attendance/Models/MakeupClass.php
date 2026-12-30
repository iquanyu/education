<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 补课安排（矩阵实体 11：只能同日跨班、同课程）。
 *
 * 净效果：每节补课只扣 1 次课次，且流水记在补入班
 * （原班展示行 status=makeup 不扣，补入班记录扣）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $original_class_id
 * @property Carbon $original_date
 * @property int $makeup_class_id
 * @property Carbon $makeup_date
 * @property MakeupStatus $status
 */
class MakeupClass extends Model
{
    protected $fillable = [
        'student_id',
        'original_class_id',
        'original_date',
        'makeup_class_id',
        'makeup_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'original_date' => 'date',
            'makeup_date' => 'date',
            'status' => MakeupStatus::class,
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
     * 原班级（Scheduling 域）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function originalClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'original_class_id');
    }

    /**
     * 补入班级（Scheduling 域）。
     *
     * @return BelongsTo<CourseClass, $this>
     */
    public function makeupClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'makeup_class_id');
    }

    /**
     * 按原课日期过滤（半开区间，同 AttendanceRecord::scopeOnDate）。
     *
     * @param  Builder<MakeupClass>  $query
     * @return Builder<MakeupClass>
     */
    public function scopeOnOriginalDate(Builder $query, Carbon $date): Builder
    {
        return $query
            ->where('original_date', '>=', $date->copy()->startOfDay())
            ->where('original_date', '<', $date->copy()->addDay()->startOfDay());
    }

    /**
     * 按补课日期过滤（半开区间）。
     *
     * @param  Builder<MakeupClass>  $query
     * @return Builder<MakeupClass>
     */
    public function scopeOnMakeupDate(Builder $query, Carbon $date): Builder
    {
        return $query
            ->where('makeup_date', '>=', $date->copy()->startOfDay())
            ->where('makeup_date', '<', $date->copy()->addDay()->startOfDay());
    }
}
