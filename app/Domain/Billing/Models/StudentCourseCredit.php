<?php

namespace App\Domain\Billing\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 课次余额账本（学员×课程一行；余额 ≡ 流水汇总，复式不变量的投影侧，
 * 写入口唯一 = CreditLedgerService::applyDelta）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_id
 * @property int $lesson_credit 可负（负数=欠课）
 */
class StudentCourseCredit extends Model
{
    protected $fillable = [
        'student_id',
        'course_id',
        'lesson_credit',
    ];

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
     * 课程（Catalog 域）。
     *
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
