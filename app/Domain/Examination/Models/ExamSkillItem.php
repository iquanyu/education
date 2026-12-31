<?php

namespace App\Domain\Examination\Models;

use App\Domain\Examination\Services\ExamService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * 考试知识点（老仓 ExamSkillItem 移植；适用年级走 exam_skill_item_grades 目录关联，
 * 考试挂载走 exam_exam_skill_item pivot，两者独立）。
 *
 * @property int $id
 * @property int $exam_skill_category_id
 * @property string $name
 * @property int $sort
 */
class ExamSkillItem extends Model
{
    protected $fillable = [
        'exam_skill_category_id',
        'name',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<ExamSkillCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExamSkillCategory::class, 'exam_skill_category_id');
    }

    /**
     * 挂载的考试（pivot 带 grade：同条目可挂多个年级）。
     *
     * @return BelongsToMany<Exam, $this>
     */
    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_exam_skill_item')
            ->withPivot('grade')
            ->withTimestamps();
    }

    /** @return HasMany<ExamSkillItemGrade, $this> */
    public function gradeLinks(): HasMany
    {
        return $this->hasMany(ExamSkillItemGrade::class);
    }

    /**
     * 同步适用年级目录关联（事务内全删重插，按年级序归一，老仓口径）。
     *
     * @param  list<string>  $grades
     */
    public function syncGrades(array $grades): void
    {
        $normalized = collect($grades)
            ->map(fn ($grade): string => (string) $grade)
            ->filter(fn (string $grade): bool => $grade !== '' && ExamService::gradeOrder($grade) !== 999)
            ->unique()
            ->sortBy(fn (string $grade): int => ExamService::gradeOrder($grade))
            ->values()
            ->all();

        DB::transaction(function () use ($normalized): void {
            $this->gradeLinks()->delete();

            if ($normalized === []) {
                return;
            }

            $this->gradeLinks()->createMany(
                array_map(fn (string $grade): array => ['grade' => $grade], $normalized),
            );
        });
    }

    /**
     * @return list<string>
     */
    public function associatedGrades(): array
    {
        return $this->gradeLinks
            ->pluck('grade')
            ->map(fn ($grade): string => (string) $grade)
            ->unique()
            ->sortBy(fn (string $grade): int => ExamService::gradeOrder($grade))
            ->pipe(fn ($grades): array => array_values($grades->all()));
    }
}
