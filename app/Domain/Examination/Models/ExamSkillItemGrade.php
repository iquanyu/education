<?php

namespace App\Domain\Examination\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 知识点适用年级目录关联。
 *
 * @property int $id
 * @property int $exam_skill_item_id
 * @property string $grade
 */
class ExamSkillItemGrade extends Model
{
    protected $fillable = [
        'exam_skill_item_id',
        'grade',
    ];

    /** @return BelongsTo<ExamSkillItem, $this> */
    public function skillItem(): BelongsTo
    {
        return $this->belongsTo(ExamSkillItem::class);
    }
}
