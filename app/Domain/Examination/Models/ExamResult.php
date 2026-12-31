<?php

namespace App\Domain\Examination\Models;

use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 考试成绩（每考每生一条；trend 与本人上一场考试百分比比较）。
 *
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property int|null $course_class_id
 * @property string $score
 * @property string $total_score
 * @property string $trend
 * @property float $percentage
 * @property string $grade
 * @property string $grade_label
 */
class ExamResult extends Model
{
    protected $fillable = [
        'exam_id',
        'student_id',
        'course_class_id',
        'score',
        'total_score',
        'remark',
        'trend',
    ];

    protected $appends = [
        'percentage',
        'grade',
        'grade_label',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'total_score' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<CourseClass, $this> */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class);
    }

    public function getPercentageAttribute(): float
    {
        $total = (float) $this->total_score;

        return $total <= 0 ? 0.0 : round((float) $this->score / $total * 100, 2);
    }

    public function getGradeAttribute(): string
    {
        return match (true) {
            $this->percentage >= 90 => 'A',
            $this->percentage >= 80 => 'B',
            $this->percentage >= 70 => 'C',
            $this->percentage >= 60 => 'D',
            default => 'E',
        };
    }

    public function getGradeLabelAttribute(): string
    {
        return match ($this->grade) {
            'A' => '优秀',
            'B' => '良好',
            'C' => '中等',
            'D' => '及格',
            default => '不及格',
        };
    }
}
