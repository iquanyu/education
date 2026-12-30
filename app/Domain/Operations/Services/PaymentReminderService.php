<?php

namespace App\Domain\Operations\Services;

use App\Domain\Billing\Query\OverdueQuery;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Models\PaymentReminder;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 催费提醒（老仓 PaymentReminderService 移植，站内信口径——无邮件外发）：
 * remind 记录催缴动作 + 展示复制文案；extend 展期改报名 due_date 并留痕。
 */
class PaymentReminderService
{
    public function __construct(protected OverdueQuery $overdue) {}

    /**
     * 催缴摘要（供欠费名单行内展示）。
     *
     * @param  list<int>  $studentIds
     * @param  list<int>  $classIds
     * @return array<string, array{reminder_count: int, last_reminded_at: string|null, promised_due_date: string|null}>
     */
    public function summarizeForEnrollments(array $studentIds, array $classIds): array
    {
        if ($studentIds === [] || $classIds === []) {
            return [];
        }

        $rows = PaymentReminder::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('course_class_id', $classIds)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get(['student_id', 'course_class_id', 'action', 'sent_at', 'promised_due_date']);

        $summaries = [];

        foreach ($rows as $row) {
            $key = $row->student_id.'-'.$row->course_class_id;
            $summaries[$key] ??= [
                'reminder_count' => 0,
                'last_reminded_at' => null,
                'promised_due_date' => null,
            ];

            if ($row->action === PaymentReminder::ACTION_REMIND) {
                $summaries[$key]['reminder_count']++;
                if ($summaries[$key]['last_reminded_at'] === null && $row->sent_at !== null) {
                    $summaries[$key]['last_reminded_at'] = $row->sent_at->toDateTimeString();
                }
            }

            if (
                $row->action === PaymentReminder::ACTION_EXTEND
                && $summaries[$key]['promised_due_date'] === null
                && $row->promised_due_date !== null
            ) {
                $summaries[$key]['promised_due_date'] = $row->promised_due_date->toDateString();
            }
        }

        return $summaries;
    }

    /**
     * 记录一次催缴（channel=clipboard：文案由前端复制给家长）。
     */
    public function remind(Student $student, CourseClass $class, User $actor, ?string $note = null): PaymentReminder
    {
        $this->assertActiveEnrollment($student, $class);

        return PaymentReminder::query()->create([
            'student_id' => $student->id,
            'course_class_id' => $class->id,
            'action' => PaymentReminder::ACTION_REMIND,
            'channel' => PaymentReminder::CHANNEL_CLIPBOARD,
            'sent_by' => $actor->id,
            'sent_at' => now(),
            'note' => $note,
        ]);
    }

    /**
     * 展期：报名 due_date 改为承诺还款日并留痕。
     */
    public function extend(Student $student, CourseClass $class, User $actor, string $promisedDueDate, ?string $note = null): PaymentReminder
    {
        $this->assertActiveEnrollment($student, $class);

        return DB::transaction(function () use ($student, $class, $actor, $promisedDueDate, $note): PaymentReminder {
            Enrollment::query()
                ->where('course_class_id', $class->id)
                ->where('student_id', $student->id)
                ->where('status', EnrollmentStatus::Active)
                ->update(['due_date' => $promisedDueDate]);

            return PaymentReminder::query()->create([
                'student_id' => $student->id,
                'course_class_id' => $class->id,
                'action' => PaymentReminder::ACTION_EXTEND,
                'channel' => null,
                'sent_by' => $actor->id,
                'sent_at' => now(),
                'promised_due_date' => $promisedDueDate,
                'note' => $note,
            ]);
        });
    }

    /**
     * 催缴文案（页面复制给家长用）。
     */
    public function clipboardText(Student $student, CourseClass $class): string
    {
        $overdueRows = collect($this->overdue->overdueStudents());
        $row = $overdueRows->first(fn ($item) => (int) $item['student_id'] === $student->id
            && (int) $item['class_id'] === $class->id);

        $amount = $row !== null ? (float) $row['unpaid_amount'] : 0.0;
        $greeting = $student->parent_name ?? $student->name;

        return "【课栈】{$greeting}家长您好，"
            ."「{$class->name}」课程尚有费用未结清（¥".number_format($amount, 2).'），'
            .'请尽快联系教务完成缴费，谢谢！';
    }

    protected function assertActiveEnrollment(Student $student, CourseClass $class): void
    {
        $exists = Enrollment::query()
            ->where('course_class_id', $class->id)
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'student_id' => '该学员不在此班级的有效报名中。',
            ]);
        }
    }
}
