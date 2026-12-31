<?php

namespace App\Domain\Student\Models;

use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use App\Domain\Student\Data\Gender;
use App\Domain\Student\Data\ParentRelation;
use App\Domain\Student\Data\StudentSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 学员档案（四标签推导自报名数据，本表无 status 字段——矩阵 §1）。
 *
 * @property int $id
 * @property string $name
 * @property Gender $gender
 * @property CarbonInterface|null $birth_date
 * @property int|null $school_id
 * @property string|null $grade
 * @property string|null $class_name
 * @property int|null $community_id
 * @property string|null $address
 * @property string|null $parent_name
 * @property string|null $parent_phone
 * @property ParentRelation $parent_relation
 * @property StudentSource $source
 * @property int|null $referred_by_student_id
 * @property string|null $remark
 * @property School|null $school
 * @property Community|null $community
 */
class Student extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'gender',
        'birth_date',
        'school_id',
        'grade',
        'class_name',
        'community_id',
        'address',
        'parent_name',
        'parent_phone',
        'parent_relation',
        'source',
        'referred_by_student_id',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'gender' => Gender::class,
            'parent_relation' => ParentRelation::class,
            'source' => StudentSource::class,
        ];
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * @return BelongsTo<Community, $this>
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_student_id');
    }

    /**
     * 自定义标签（VIP/重点/潜力股等运营分组，门店手工打）。
     *
     * @return BelongsToMany<StudentCustomTag, $this>
     */
    public function customTags(): BelongsToMany
    {
        return $this->belongsToMany(
            StudentCustomTag::class,
            'student_student_tag',
            'student_id',
            'student_tag_id',
        );
    }

    public function getAgeAttribute(): ?int
    {
        return $this->birth_date?->age;
    }

    /**
     * 同班同学（老仓 getClassmates 行为：同校+同年级+同班，排除自己）。
     *
     * @return Collection<int, Student>
     */
    public function getClassmates(int $limit = 5): Collection
    {
        if (! $this->school_id || ! $this->grade || ! $this->class_name) {
            /** @var Collection<int, Student> */
            return $this->newCollection();
        }

        /** @var Collection<int, Student> */
        return self::query()
            ->where('school_id', $this->school_id)
            ->where('grade', $this->grade)
            ->where('class_name', $this->class_name)
            ->where('id', '!=', $this->id)
            ->limit($limit)
            ->get();
    }
}
