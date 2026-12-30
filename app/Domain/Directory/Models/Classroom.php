<?php

namespace App\Domain\Directory\Models;

use App\Domain\Directory\Data\ClassroomStatus;
use Illuminate\Database\Eloquent\Model;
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
}
