<?php

namespace App\Domain\Enrollment\Services;

use App\Domain\Billing\Services\CreditLedgerService;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Enrollment\Data\EnrollmentStatus;
use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 报名写侧（老仓 ClassEnrollmentService + ClassTransferService 合并收敛）。
 *
 * 守卫（拍板 #1，服务层 fail-loud）：
 * - 学员×课程至多一条 active 报名——报名/转班全入口断言；
 * - 同一班级同一学员至多一条记录（库级 unique + 服务层前置校验）；
 * - 容量：active 报名数 < max_students（0 = 不限员）；
 * - 只有 active 班级可报名/转入。
 *
 * 老仓 duplicate blocker 不移植：重复报名在此直接抛验证异常。
 */
class EnrollmentService
{
    public function __construct(
        protected CreditLedgerService $credits,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function enroll(CourseClass $class, array $data): Enrollment
    {
        $validated = Validator::validate($data, self::enrollRules());

        return DB::transaction(function () use ($class, $validated): Enrollment {
            $class = CourseClass::query()->findOrFail($class->id);
            $student = Student::query()->findOrFail((int) $validated['student_id']);

            $this->assertClassAccepting($class);
            $this->assertCapacity($class);
            $this->assertNoActiveEnrollmentForCourse($student, $class->course_id);

            $trial = $validated['intent'] === 'trial';

            $intentFields = $trial
                ? [
                    // 老仓 buildEnrollmentPivot 对 trial 也落 enrolled_at（默认今天）：
                    // 报名日是计费锚点（报名前的课不收费），试听缺省会把全班
                    // 历史课次算进应收（QuotingService enrolled_at=null 不过滤）
                    'enrolled_at' => today(),
                    'trial_at' => today(),
                    'trial_source' => $validated['trial_source'] ?? null,
                    'payment_status' => PaymentStatus::Trial,
                ]
                : [
                    'enrolled_at' => today(),
                    'payment_status' => PaymentStatus::PendingPayment,
                ];

            // 复用模式（老仓转班 upsert 先例）：退班后的历史记录在同一班级
            // 重新报名时复活原行，保持同班至多一条记录的库级不变量。
            $existing = Enrollment::query()
                ->where('course_class_id', $class->id)
                ->where('student_id', $student->id)
                ->first();

            if ($existing !== null) {
                if ($existing->status === EnrollmentStatus::Active) {
                    throw ValidationException::withMessages([
                        'student_id' => "「{$student->name}」已在此班级在读",
                    ]);
                }

                if ($existing->status === EnrollmentStatus::Finished) {
                    throw ValidationException::withMessages([
                        'student_id' => "「{$student->name}」在此班级已有结课记录，不能重复报名",
                    ]);
                }

                $existing->update([
                    'status' => EnrollmentStatus::Active,
                    'dropped_at' => null,
                    'drop_reason' => null,
                    'due_date' => $validated['due_date'] ?? null,
                    'remark' => $validated['remark'] ?? $existing->remark,
                    ...$intentFields,
                ]);

                OperationLogService::logEnroll(
                    OperationLog::MODULE_ENROLLMENT,
                    "「{$student->name}」报名「{$class->name}」（复用历史报名行）",
                    $existing,
                );

                return $existing;
            }

            $enrollment = Enrollment::create([
                'course_class_id' => $class->id,
                'course_id' => $class->course_id,
                'student_id' => $student->id,
                'status' => EnrollmentStatus::Active,
                'due_date' => $validated['due_date'] ?? null,
                'remark' => $validated['remark'] ?? null,
                ...$intentFields,
            ]);

            OperationLogService::logEnroll(
                OperationLog::MODULE_ENROLLMENT,
                "「{$student->name}」报名「{$class->name}」",
                $enrollment,
            );

            return $enrollment;
        });
    }

    /**
     * 确认报名（试听转报名）：记录确认日，缴费状态从试听转待缴费。
     */
    /**
     * @param  array<string, mixed>  $data
     */
    public function confirm(Enrollment $enrollment, array $data): Enrollment
    {
        $validated = Validator::validate($data, [
            'due_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($enrollment, $validated): void {
            if ($enrollment->status !== EnrollmentStatus::Active) {
                throw ValidationException::withMessages([
                    'enrollment' => '只有在读报名才能确认',
                ]);
            }

            $enrollment->update([
                'confirmed_at' => today(),
                'due_date' => $validated['due_date'] ?? $enrollment->due_date,
                'payment_status' => $enrollment->payment_status === PaymentStatus::Trial
                    ? PaymentStatus::PendingPayment
                    : $enrollment->payment_status,
            ]);
        });

        return $enrollment;
    }

    /**
     * 退班（留痕：日期 + 原因不可抹除）。
     */
    /**
     * @param  array<string, mixed>  $data
     */
    public function drop(Enrollment $enrollment, array $data): Enrollment
    {
        $validated = Validator::validate($data, [
            'drop_reason' => ['nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($enrollment, $validated): void {
            if ($enrollment->status !== EnrollmentStatus::Active) {
                throw ValidationException::withMessages([
                    'enrollment' => '只有在读报名才能退班',
                ]);
            }

            $enrollment->update([
                'status' => EnrollmentStatus::Dropped,
                'dropped_at' => today(),
                'drop_reason' => $validated['drop_reason'] ?? null,
            ]);

            OperationLogService::logWithdraw(
                OperationLog::MODULE_ENROLLMENT,
                "「{$enrollment->student->name}」退出「{$enrollment->courseClass->name}」",
                $enrollment,
            );
        });

        return $enrollment;
    }

    /**
     * 转班（老仓模式：from 行 dropped 留痕 + to 行 upsert + 转班记录）。
     *
     * 跨课程时事务内整体结转课次余额（transferCourseBalance：lot 逐笔
     * 保留现金来源，负余额整体结转）；同课程余额归属不变，lessons_moved=0。
     *
     * @param  array<string, mixed>  $data
     */
    public function transfer(Student $student, CourseClass $fromClass, CourseClass $toClass, User $actor, array $data): Enrollment
    {
        $validated = Validator::validate($data, [
            'effective_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($student, $fromClass, $toClass, $actor, $validated): Enrollment {
            $fromClass = CourseClass::query()->findOrFail($fromClass->id);
            $toClass = CourseClass::query()->findOrFail($toClass->id);

            $this->assertClassAccepting($fromClass);
            $this->assertClassAccepting($toClass);

            if ($fromClass->id === $toClass->id) {
                throw ValidationException::withMessages([
                    'to_class_id' => '目标班级不能与原班级相同',
                ]);
            }

            $this->assertCapacity($toClass);

            $enrollment = Enrollment::query()
                ->where('course_class_id', $fromClass->id)
                ->where('student_id', $student->id)
                ->first();

            if ($enrollment === null || $enrollment->status !== EnrollmentStatus::Active) {
                throw ValidationException::withMessages([
                    'student_id' => "「{$student->name}」在原班级没有在读报名",
                ]);
            }

            // 学员×课程唯一 active：跨课程转入时，目标课程不得已有其它在读报名
            if ($fromClass->course_id !== $toClass->course_id) {
                $this->assertNoActiveEnrollmentForCourse($student, $toClass->course_id);
            }

            // 跨课程转班：余额整体结转（Phase 4 切片 8 接线点收口；同课程不迁移）
            $lessonsMoved = $fromClass->course_id !== $toClass->course_id
                ? $this->credits->transferCourseBalance(
                    $student,
                    (int) $fromClass->course_id,
                    (int) $toClass->course_id,
                    (int) $fromClass->id,
                    (int) $toClass->id,
                    $actor->id,
                )
                : 0;

            $enrollment->update([
                'status' => EnrollmentStatus::Dropped,
                'dropped_at' => $validated['effective_on'],
                'drop_reason' => "转班至「{$toClass->name}」",
            ]);

            $toFields = [
                'course_id' => $toClass->course_id,
                'status' => EnrollmentStatus::Active,
                'payment_status' => $enrollment->payment_status,
                'trial_at' => $enrollment->trial_at,
                'trial_source' => $enrollment->trial_source,
                'enrolled_at' => $validated['effective_on'],
                'confirmed_at' => $enrollment->confirmed_at,
                'due_date' => $enrollment->due_date,
                'remark' => $enrollment->remark,
            ];

            $toExisting = Enrollment::query()
                ->where('course_class_id', $toClass->id)
                ->where('student_id', $student->id)
                ->first();

            $toEnrollment = $toExisting ?? new Enrollment([
                'course_class_id' => $toClass->id,
                'student_id' => $student->id,
            ]);

            $toEnrollment->fill($toFields)->save();

            DB::table('class_transfers')->insert([
                'student_id' => $student->id,
                'from_class_id' => $fromClass->id,
                'to_class_id' => $toClass->id,
                'from_course_id' => $fromClass->course_id,
                'to_course_id' => $toClass->course_id,
                'lessons_moved' => $lessonsMoved,
                'actor_id' => $actor->id,
                'note' => $validated['note'] ?? null,
                'effective_on' => $validated['effective_on'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            OperationLogService::log(
                OperationLog::MODULE_ENROLLMENT,
                OperationLog::ACTION_TRANSFER,
                "「{$student->name}」由「{$fromClass->name}」转班至「{$toClass->name}」（结转 {$lessonsMoved} 节）",
                $toEnrollment->getMorphClass(),
                $toEnrollment->id,
            );

            return $toEnrollment;
        });
    }

    /**
     * 学员×课程至多一条 active（拍板 #1）。
     */
    protected function assertNoActiveEnrollmentForCourse(Student $student, int $courseId): void
    {
        $exists = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_id', $courseId)
            ->where('status', EnrollmentStatus::Active)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'student_id' => "「{$student->name}」在该课程已有在读报名（学员×课程至多一条在读，重复报名请先退班或转班）",
            ]);
        }
    }

    protected function assertClassAccepting(CourseClass $class): void
    {
        // 课程结课防线（Phase 7 切片 5）：结课课程上的报名/转入全拒
        $courseStatus = $class->relationLoaded('course')
            ? $class->course->status
            : Course::query()->whereKey($class->course_id)->value('status');

        // value() 带 enum cast 返回枚举实例，须解包再比字符串
        $courseStatusValue = $courseStatus instanceof CourseStatus ? $courseStatus->value : $courseStatus;
        if ($courseStatusValue === CourseStatus::Finished->value) {
            throw ValidationException::withMessages([
                'course_class_id' => '课程已结课，不能报名或转入',
            ]);
        }

        if ($class->status !== ClassStatus::Active) {
            throw ValidationException::withMessages([
                'course_class_id' => "班级「{$class->name}」不是开课中状态，不能报名或转入",
            ]);
        }
    }

    protected function assertCapacity(CourseClass $class): void
    {
        if ($class->max_students > 0 && $class->activeEnrollmentCount() >= $class->max_students) {
            throw ValidationException::withMessages([
                'course_class_id' => "班级「{$class->name}」已满员（上限 {$class->max_students} 人）",
            ]);
        }
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function enrollRules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'intent' => ['required', Rule::in(['enroll', 'trial'])],
            'trial_source' => ['required_if:intent,trial', 'nullable', 'string', 'max:32'],
            'due_date' => ['nullable', 'date'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
