<?php

namespace App\Domain\Enrollment\Query;

use App\Domain\Access\Data\Sensitive;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Collection;

/**
 * 班级名单读侧（PII DTO，中央脱敏）。
 */
class RosterQuery
{
    /**
     * 班级全部报名记录（含历史），按在读优先、姓名排序。
     *
     * @return Collection<int, RosterEntryDto>
     */
    public function forClass(CourseClass $class): Collection
    {
        return Enrollment::query()
            ->where('course_class_id', $class->id)
            ->with(['student:id,name,grade,gender,parent_name,parent_phone'])
            ->orderByRaw('case when status = "active" then 0 else 1 end')
            ->orderBy('student_id')
            ->get()
            ->map(fn (Enrollment $enrollment) => RosterEntryDto::from($enrollment));
    }

    /**
     * 学员的全部报名（学员详情用，Phase 3+ 接线）。
     *
     * @return Collection<int, RosterEntryDto>
     */
    public function forStudent(Student $student): Collection
    {
        return Enrollment::query()
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Enrollment $enrollment) => RosterEntryDto::from($enrollment));
    }
}

/**
 * 名单行 DTO（parent_phone 声明 PII，序列化时中央脱敏）。
 */
class RosterEntryDto
{
    public function __construct(
        public int $id,
        public int $studentId,
        public string $studentName,
        public ?string $grade,
        public ?string $genderLabel,
        public ?string $parentName,
        #[Sensitive]
        public ?string $parentPhone,
        public EnrollmentStatus $status,
        public ?string $statusLabel,
        public PaymentStatus $paymentStatus,
        public ?string $paymentStatusLabel,
        public ?string $trialAt,
        public ?string $enrolledAt,
        public ?string $confirmedAt,
        public ?string $droppedAt,
        public ?string $dropReason,
        public ?string $remark,
    ) {}

    public static function from(Enrollment $enrollment): self
    {
        $student = $enrollment->student;

        return new self(
            id: $enrollment->id,
            studentId: $enrollment->student_id,
            studentName: $student->name,
            grade: $student?->grade,
            genderLabel: $student?->gender?->label(),
            parentName: $student?->parent_name,
            parentPhone: $student?->parent_phone,
            status: $enrollment->status,
            statusLabel: $enrollment->status->label(),
            paymentStatus: $enrollment->payment_status,
            paymentStatusLabel: $enrollment->payment_status->label(),
            trialAt: $enrollment->trial_at?->format('Y-m-d'),
            enrolledAt: $enrollment->enrolled_at?->format('Y-m-d'),
            confirmedAt: $enrollment->confirmed_at?->format('Y-m-d'),
            droppedAt: $enrollment->dropped_at?->format('Y-m-d'),
            dropReason: $enrollment->drop_reason,
            remark: $enrollment->remark,
        );
    }
}
