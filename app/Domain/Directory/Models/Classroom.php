<?php

namespace App\Domain\Directory\Models;

use App\Domain\Directory\Data\ClassroomStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 教室（机构自有教学场地）。
 *
 * @property int $id
 * @property string $name
 * @property ClassroomStatus $status
 * @property list<string>|null $facilities
 */
class Classroom extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'building',
        'floor',
        'capacity',
        'facilities',
        'remark',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'facilities' => 'array',
            'status' => ClassroomStatus::class,
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status->label();
    }

    /**
     * 排课班级（Scheduling 域落库时接线；域间禁直连，此关系仅供本域删除保护使用）。
     *
     * @return HasMany<CourseClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class);
    }
}
