<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Data\CourseType;
use App\Domain\Catalog\Data\GradeType;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * 课程（目录属性：is_enrollable 可随时切换；finished 由结课流程写入，不可逆）。
 *
 * @property int $id
 * @property string $name
 * @property CourseType $course_type
 * @property GradeType $grade_type
 * @property string|null $grade
 * @property int $total_lessons
 * @property int $lesson_duration
 * @property string $lesson_price
 * @property string|null $total_price
 * @property CourseStatus $status
 * @property bool $is_enrollable
 * @property Carbon|null $finished_at
 * @property int|null $finished_by
 */
class Course extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'course_type',
        'grade_type',
        'grade',
        'total_lessons',
        'lesson_duration',
        'lesson_price',
        'total_price',
        'status',
        'is_enrollable',
        'start_date',
        'end_date',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'course_type' => CourseType::class,
            'grade_type' => GradeType::class,
            'status' => CourseStatus::class,
            'is_enrollable' => 'boolean',
            'finished_at' => 'datetime',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * 课程下的班级（Scheduling 域）。
     *
     * @return HasMany<CourseClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class);
    }

    /**
     * 结课报告（Finishing 域；一课一份不可变快照）。
     *
     * @return HasOne<CourseFinishReport, $this>
     */
    public function finishReport(): HasOne
    {
        return $this->hasOne(CourseFinishReport::class)
            ->whereNull('class_id');
    }

    /**
     * 结课剩余权益（Finishing 域）。
     *
     * @return HasMany<CourseFinishBalance, $this>
     */
    public function finishBalances(): HasMany
    {
        return $this->hasMany(CourseFinishBalance::class);
    }

    /**
     * 目录可见（建班下拉、余额转入目标的过滤条件，矩阵 #16）。
     */
    public function isEnrollable(): bool
    {
        return $this->status === CourseStatus::Active && $this->is_enrollable;
    }
}
