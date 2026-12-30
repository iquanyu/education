<?php

namespace App\Domain\Finishing\Models;

use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 学员结课不可变快照（矩阵 #15）：学员结课动作写入。
 *
 * 存在快照且无 active 报名 = 推导态「离校」（StudentTagResolver 探针）。
 * 不生成 CourseFinishBalance——余额保留在课次账，课程结课时按
 * preFinishedBalanceRows 规则补录台账。
 *
 * @property int $id
 * @property int $student_id
 * @property Carbon $finished_at
 * @property int|null $finished_by
 * @property array<int, array<string, mixed>> $enrollments_snapshot
 * @property array<int, array<string, mixed>> $balances_snapshot
 * @property array<int, array<string, mixed>>|null $warnings_confirmed
 */
class StudentFinishReport extends Model
{
    protected $fillable = [
        'student_id',
        'finished_at',
        'finished_by',
        'enrollments_snapshot',
        'balances_snapshot',
        'warnings_confirmed',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
            'enrollments_snapshot' => 'array',
            'balances_snapshot' => 'array',
            'warnings_confirmed' => 'array',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }
}
