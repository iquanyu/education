<?php

namespace App\Domain\Finishing\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 课程结课报告（不可变快照，一课一份）。
 *
 * @property int $id
 * @property int $course_id
 * @property int|null $class_id
 * @property Carbon $finished_at
 * @property int|null $finished_by
 * @property array<string, mixed>|null $stats
 */
class CourseFinishReport extends Model
{
    protected $fillable = [
        'course_id',
        'class_id',
        'finished_at',
        'finished_by',
        'class_count',
        'settled_students',
        'debt_settlement_amount',
        'final_monthly_amount',
        'collected_amount',
        'carried_lessons',
        'canceled_installments',
        'voided_schedules',
        'completed_makeups',
        'historical_debt_students',
        'historical_debt_lessons',
        'historical_debt_amount',
        'balance_students',
        'balance_lessons',
        'balance_cash_lessons',
        'balance_noncash_lessons',
        'balance_cash_amount',
        'stats',
    ];

    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
            'debt_settlement_amount' => 'decimal:2',
            'final_monthly_amount' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'historical_debt_amount' => 'decimal:2',
            'balance_cash_amount' => 'decimal:2',
            'stats' => 'array',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<CourseClass, $this> */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }

    /** @return HasMany<CourseFinishBalance, $this> */
    public function balances(): HasMany
    {
        return $this->hasMany(CourseFinishBalance::class, 'report_id');
    }
}
