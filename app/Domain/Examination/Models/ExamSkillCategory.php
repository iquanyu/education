<?php

namespace App\Domain\Examination\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 知识点分类（老仓 ExamSkillCategory 移植）。
 *
 * @property int $id
 * @property string $name
 * @property int $sort
 */
class ExamSkillCategory extends Model
{
    protected $fillable = [
        'name',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<ExamSkillItem, $this> */
    public function skillItems(): HasMany
    {
        return $this->hasMany(ExamSkillItem::class);
    }
}
