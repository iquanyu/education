<?php

namespace App\Domain\Scheduling\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 班级停课区间（矩阵实体 4：事实表，多次停复课各自留痕，结束后永久只读）。
 *
 * ended_on 为 null = 开放区间（停课中）；复课动作关闭区间，
 * ended_on = 复课日前一天（闭区间 [started_on, ended_on]）。
 *
 * @property int $id
 * @property int $course_class_id
 * @property Carbon $started_on
 * @property Carbon|null $ended_on
 * @property string|null $reason
 * @property int|null $suspended_by
 * @property int|null $resumed_by
 */
class CourseClassSuspension extends Model
{
    protected $fillable = [
        'course_class_id',
        'started_on',
        'ended_on',
        'reason',
        'suspended_by',
        'resumed_by',
    ];

    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'ended_on' => 'date',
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
     * 停课操作人（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function suspender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /**
     * 复课操作人（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function resumer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resumed_by');
    }

    /**
     * 只查开放区间（停课中）。
     *
     * @param  Builder<CourseClassSuspension>  $query
     * @return Builder<CourseClassSuspension>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_on');
    }

    /**
     * 某日期是否落在停课区间内（闭区间）。
     */
    public function covers(Carbon $date): bool
    {
        return $date >= $this->started_on
            && ($this->ended_on === null || $date <= $this->ended_on);
    }
}
