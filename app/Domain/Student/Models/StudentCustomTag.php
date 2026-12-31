<?php

namespace App\Domain\Student\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * 学员自定义标签字典（老仓 student_tags 恢复）。
 *
 * @property int $id
 * @property string $name
 */
class StudentCustomTag extends Model
{
    protected $table = 'student_tags';

    protected $fillable = ['name'];

    /**
     * @return BelongsToMany<Student, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(
            Student::class,
            'student_student_tag',
            'student_tag_id',
            'student_id',
        );
    }
}
