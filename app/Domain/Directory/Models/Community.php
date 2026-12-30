<?php

namespace App\Domain\Directory\Models;

use App\Domain\Student\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 小区（学员居住地，地推拓客场景）。
 *
 * @property int $id
 * @property string $name
 */
class Community extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'address',
        'remark',
    ];

    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}
