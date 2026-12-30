<?php

namespace App\Domain\Faculty\Models;

use App\Domain\Faculty\Data\TeacherStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * 教师档案（可关联登录账号，账号角色恒为 teacher）。
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $title
 * @property string|null $bio
 * @property TeacherStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Teacher extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'phone',
        'email',
        'title',
        'hourly_rate',
        'bio',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TeacherStatus::class,
            'hourly_rate' => 'decimal:2',
        ];
    }

    /**
     * 关联登录账号（跨域只读，登录能力属 Access 域）。
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status->label();
    }
}
