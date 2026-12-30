<?php

namespace App\Domain\Operations\Models;

use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 催费提醒留痕（remind 催缴 / extend 展期）。
 *
 * @property int $id
 * @property int $student_id
 * @property int $course_class_id
 * @property string $action
 * @property string|null $channel
 * @property int|null $sent_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $promised_due_date
 */
class PaymentReminder extends Model
{
    public const ACTION_REMIND = 'remind';

    public const ACTION_EXTEND = 'extend';

    public const CHANNEL_CLIPBOARD = 'clipboard';

    protected $fillable = [
        'student_id',
        'course_class_id',
        'action',
        'channel',
        'sent_by',
        'sent_at',
        'promised_due_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'promised_due_date' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<CourseClass, $this> */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
