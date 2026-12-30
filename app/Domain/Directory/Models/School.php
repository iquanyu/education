<?php

namespace App\Domain\Directory\Models;

use App\Domain\Directory\Data\SchoolType;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 学校（学员就读的公立/私立学校，非机构校区）。
 *
 * @property int $id
 * @property string $name
 * @property SchoolType $type
 */
class School extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'district',
        'address',
        'type',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'type' => SchoolType::class,
        ];
    }

    /**
     * 就读学员（Student 域落库时接线；域间禁直连，此关系仅供本域内部使用）。
     */
    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}
