<?php

namespace App\Domain\Examination\Models;

use App\Domain\Directory\Models\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 考试作文题（每考每校每年级一条）。
 *
 * @property int $id
 * @property int $exam_id
 * @property int $school_id
 * @property string $grade
 * @property string $topic
 */
class ExamEssayTopic extends Model
{
    protected $fillable = [
        'exam_id',
        'school_id',
        'grade',
        'topic',
    ];

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
