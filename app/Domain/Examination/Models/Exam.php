<?php

namespace App\Domain\Examination\Models;

use App\Domain\Examination\Data\ExamType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 考试（老仓 Exam 移植）。
 *
 * @property int $id
 * @property string $name
 * @property Carbon $exam_date
 * @property ExamType $exam_type
 * @property string $exam_type_label
 * @property string $half_year_label
 * @property string $display_name
 * @property float|null $exam_results_avg_score
 */
class Exam extends Model
{
    protected $fillable = [
        'name',
        'exam_date',
        'exam_type',
    ];

    protected $appends = [
        'exam_type_label',
        'half_year_label',
        'display_name',
    ];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'exam_type' => ExamType::class,
        ];
    }

    /** @return HasMany<ExamResult, $this> */
    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    /** @return HasMany<ExamEssayTopic, $this> */
    public function essayTopics(): HasMany
    {
        return $this->hasMany(ExamEssayTopic::class);
    }

    /**
     * 挂载知识点（同条目可挂多个年级，pivot 带 grade）。
     *
     * @return BelongsToMany<ExamSkillItem, $this>
     */
    public function skillItems(): BelongsToMany
    {
        return $this->belongsToMany(ExamSkillItem::class, 'exam_exam_skill_item')
            ->withPivot('grade')
            ->withTimestamps();
    }

    public function getExamTypeLabelAttribute(): string
    {
        return $this->exam_type->label();
    }

    /**
     * 上半年/下半年（1-6 月上半年）。
     */
    public function getHalfYearLabelAttribute(): string
    {
        return (int) $this->exam_date->format('n') <= 6 ? '上半年' : '下半年';
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name.'（'.$this->half_year_label.'）';
    }

    public function getAverageScoreAttribute(): float
    {
        return round((float) ($this->examResults()->avg('score') ?? 0), 2);
    }

    public function getMaxScoreAttribute(): float
    {
        return round((float) ($this->examResults()->max('score') ?? 0), 2);
    }

    public function getMinScoreAttribute(): float
    {
        return round((float) ($this->examResults()->min('score') ?? 0), 2);
    }

    /**
     * 及格率（已录入口径：通过 / 已录入 × 100；分母全员口径在 ExamService 详情里算）。
     */
    public function getPassRateAttribute(): float
    {
        $total = $this->examResults()->count();

        if ($total === 0) {
            return 0.0;
        }

        $passed = $this->examResults()
            ->get()
            ->filter(fn (ExamResult $result): bool => $result->percentage >= self::passPercent())
            ->count();

        return round($passed / $total * 100, 2);
    }

    /**
     * 及格线百分比（config 钳制 1-100）。
     */
    public static function passPercent(): int
    {
        return max(1, min(100, (int) config('edu.exam_pass_percent', 60)));
    }
}
