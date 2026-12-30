<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\AttendanceRecordHistory;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Services\ScheduleConflictService;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 补课写侧（老仓 scheduleMakeup/completeMakeup/cancelMakeup 移植）。
 *
 * 闭环语义（矩阵 §7.2）：只能同日跨班、同课程；
 * 安排 → 原班记录锁为 leave（remark 标补课去向）+ MakeupClass(pending)；
 * 完成 → 原班记录改 makeup（展示不扣次）+ 补入班记录 makeup+check_in（扣 1 次，
 *         流水记在补入班）——净效果每节补课只扣 1 次；
 * 取消 → 仅 pending；按 history 回滚原状态（补课安排创建的记录无历史则删除）。
 *
 * 课次账同步（Phase 4 接线点）在三个操作的写事务内触发。
 */
class MakeupService
{
    public function __construct(
        protected ScheduleConflictService $conflicts,
        protected SyncsAttendanceConsumption $creditSync,
    ) {}

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function scheduleRules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'original_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'original_date' => ['required', 'date'],
            'makeup_class_id' => ['required', 'integer', 'exists:course_classes,id', 'different:original_class_id'],
            // 只能同日跨班（老仓拍板：makeup_date == original_date）
            'makeup_date' => ['required', 'date', 'same:original_date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function schedule(array $data, User $actor): MakeupClass
    {
        $originalClass = CourseClass::query()->findOrFail((int) $data['original_class_id']);
        $makeupClass = CourseClass::query()->findOrFail((int) $data['makeup_class_id']);
        $studentId = (int) $data['student_id'];
        $date = Carbon::parse($data['original_date'])->startOfDay();

        return DB::transaction(function () use ($originalClass, $makeupClass, $studentId, $date, $actor): MakeupClass {
            $originalClass = CourseClass::query()->lockForUpdate()->findOrFail($originalClass->id);
            $makeupClass = CourseClass::query()->lockForUpdate()->findOrFail($makeupClass->id);

            $this->assertClassWritableForMakeup($originalClass);
            $this->assertClassWritableForMakeup($makeupClass);

            if ($originalClass->course_id !== $makeupClass->course_id) {
                throw ValidationException::withMessages([
                    'makeup_class_id' => '只能安排到同课程的其他班级',
                ]);
            }

            if (! in_array($date->toDateString(), $makeupClass->class_dates ?? [], true)) {
                throw ValidationException::withMessages([
                    'makeup_class_id' => '补课日期不在目标班级的课表内',
                ]);
            }

            if ($makeupClass->max_students > 0 && $makeupClass->activeEnrollmentCount() >= $makeupClass->max_students) {
                throw ValidationException::withMessages([
                    'makeup_class_id' => "目标班级已满员（上限 {$makeupClass->max_students} 人）",
                ]);
            }

            // 补入班当天教师/教室冲突重检（补入班自身课表不算冲突）
            $conflicts = $this->conflicts->findConflicts(
                $makeupClass->teacher_id,
                $makeupClass->classroom_id,
                $makeupClass->start_time,
                $makeupClass->end_time,
                [$date->toDateString()],
                $makeupClass->id,
            );

            if ($conflicts !== []) {
                throw ValidationException::withMessages([
                    'makeup_class_id' => $conflicts[0]['message'],
                ]);
            }

            $exists = MakeupClass::query()
                ->where('student_id', $studentId)
                ->where('original_class_id', $originalClass->id)
                ->onOriginalDate($date)
                ->whereIn('status', [MakeupStatus::Pending, MakeupStatus::Completed])
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'student_id' => '该学员该课次已有补课安排（待完成或已完成）',
                ]);
            }

            // 原班当天记录 upsert 为 leave（remark 标补课去向）
            $record = AttendanceRecord::query()
                ->where('student_id', $studentId)
                ->where('course_class_id', $originalClass->id)
                ->onDate($date)
                ->lockForUpdate()
                ->first();

            $previous = $record?->status;

            if ($record === null) {
                $record = AttendanceRecord::create([
                    'student_id' => $studentId,
                    'course_class_id' => $originalClass->id,
                    'class_date' => $date,
                    'status' => AttendanceStatus::Leave,
                    'remark' => "已安排同日补课（待完成）→ {$makeupClass->name}",
                ]);
            } else {
                $record->update([
                    'status' => AttendanceStatus::Leave,
                    'remark' => "已安排同日补课（待完成）→ {$makeupClass->name}",
                ]);
            }

            if ($previous !== AttendanceStatus::Leave) {
                $this->logChange($record, $previous, AttendanceStatus::Leave, '安排补课', $actor);
            }

            // 状态翻转（如 present → leave）触发课次冲正
            $this->creditSync->sync($record);

            return MakeupClass::create([
                'student_id' => $studentId,
                'original_class_id' => $originalClass->id,
                'original_date' => $date,
                'makeup_class_id' => $makeupClass->id,
                'makeup_date' => $date,
                'status' => MakeupStatus::Pending,
            ]);
        });
    }

    public function complete(MakeupClass $makeup, User $actor): MakeupClass
    {
        return DB::transaction(function () use ($makeup, $actor): MakeupClass {
            $makeup = MakeupClass::query()->lockForUpdate()->findOrFail($makeup->id);

            if ($makeup->status !== MakeupStatus::Pending) {
                throw ValidationException::withMessages([
                    'makeup' => '只有待完成的补课才能完成',
                ]);
            }

            $originalClass = CourseClass::query()->lockForUpdate()->findOrFail($makeup->original_class_id);
            $makeupClass = CourseClass::query()->lockForUpdate()->findOrFail($makeup->makeup_class_id);

            $this->assertClassWritableForMakeup($originalClass);
            $this->assertClassWritableForMakeup($makeupClass);

            $date = $makeup->makeup_date;

            if ($date->isFuture()) {
                throw ValidationException::withMessages([
                    'makeup' => '不能完成未来日期的补课',
                ]);
            }

            if (! in_array($date->toDateString(), $makeupClass->class_dates ?? [], true)) {
                throw ValidationException::withMessages([
                    'makeup' => '补课日期不在目标班级课表内（课表可能已变更）',
                ]);
            }

            // 1. 原班记录 → makeup（展示行，不扣次）
            $originalRecord = AttendanceRecord::query()
                ->where('student_id', $makeup->student_id)
                ->where('course_class_id', $originalClass->id)
                ->onDate($makeup->original_date)
                ->lockForUpdate()
                ->first();

            if ($originalRecord === null) {
                throw ValidationException::withMessages([
                    'makeup' => '原班考勤记录缺失，请先在原班点名',
                ]);
            }

            $previousOriginal = $originalRecord->status;
            $originalRecord->update([
                'status' => AttendanceStatus::Makeup,
                'remark' => "本节已在【{$makeupClass->name}】补回",
            ]);
            $this->logChange($originalRecord, $previousOriginal, AttendanceStatus::Makeup, '完成补课', $actor);
            $this->creditSync->sync($originalRecord);

            // 2. 补入班记录 → makeup + check_in（此处扣 1 次，流水记补入班）
            $targetRecord = AttendanceRecord::query()
                ->where('student_id', $makeup->student_id)
                ->where('course_class_id', $makeupClass->id)
                ->onDate($date)
                ->lockForUpdate()
                ->first();

            if ($targetRecord === null) {
                $targetRecord = AttendanceRecord::create([
                    'student_id' => $makeup->student_id,
                    'course_class_id' => $makeupClass->id,
                    'class_date' => $date,
                    'status' => AttendanceStatus::Makeup,
                    'check_in_time' => now()->format('H:i:s'),
                    'remark' => '补课（来自【'.$originalClass->name.'】）',
                ]);
                $this->logChange($targetRecord, null, AttendanceStatus::Makeup, '补课完成', $actor);
            } else {
                $previousTarget = $targetRecord->status;
                $targetRecord->update([
                    'status' => AttendanceStatus::Makeup,
                    'check_in_time' => now()->format('H:i:s'),
                    'remark' => '补课（来自【'.$originalClass->name.'】）',
                ]);
                $this->logChange($targetRecord, $previousTarget, AttendanceStatus::Makeup, '补课完成', $actor);
            }

            $this->creditSync->sync($targetRecord);

            $makeup->update(['status' => MakeupStatus::Completed]);

            return $makeup;
        });
    }

    public function cancel(MakeupClass $makeup, User $actor): MakeupClass
    {
        return DB::transaction(function () use ($makeup, $actor): MakeupClass {
            $makeup = MakeupClass::query()->lockForUpdate()->findOrFail($makeup->id);

            if ($makeup->status !== MakeupStatus::Pending) {
                throw ValidationException::withMessages([
                    'makeup' => '只有待完成的补课才能取消',
                ]);
            }

            $originalClass = CourseClass::query()->findOrFail($makeup->original_class_id);

            // 原班 leave 记录回滚：从 history 找最近一次 to=leave 的 from_status
            $record = AttendanceRecord::query()
                ->where('student_id', $makeup->student_id)
                ->where('course_class_id', $originalClass->id)
                ->onDate($makeup->original_date)
                ->lockForUpdate()
                ->first();

            if ($record !== null) {
                $lastLeave = AttendanceRecordHistory::query()
                    ->where('attendance_record_id', $record->id)
                    ->where('to_status', AttendanceStatus::Leave)
                    ->orderByDesc('id')
                    ->first();

                $previousStatus = $lastLeave?->from_status;

                if ($previousStatus === null) {
                    // 补课安排创建的记录（无历史）：连记录带历史删除
                    AttendanceRecordHistory::query()
                        ->where('attendance_record_id', $record->id)
                        ->delete();
                    $record->delete();
                } else {
                    // 恢复为 leave 之前的状态（remark 留痕）
                    $current = $record->status;
                    $record->update([
                        'status' => $previousStatus,
                        'remark' => '已取消补课安排',
                    ]);
                    $this->logChange($record, $current, $previousStatus, '取消补课', $actor);
                    $this->creditSync->sync($record);
                }
            }

            $makeup->update(['status' => MakeupStatus::Cancelled]);

            return $makeup;
        });
    }

    protected function assertClassWritableForMakeup(CourseClass $class): void
    {
        if ($class->course->status === CourseStatus::Finished) {
            throw ValidationException::withMessages([
                'makeup_class_id' => '课程已结课，不能安排或完成补课',
            ]);
        }

        if ($class->status === ClassStatus::Finished) {
            throw ValidationException::withMessages([
                'makeup_class_id' => '班级已结课，不能安排或完成补课',
            ]);
        }
    }

    protected function logChange(
        AttendanceRecord $record,
        ?AttendanceStatus $from,
        AttendanceStatus $to,
        ?string $remark,
        User $actor,
    ): void {
        AttendanceRecordHistory::create([
            'attendance_record_id' => $record->id,
            'student_id' => $record->student_id,
            'course_class_id' => $record->course_class_id,
            'class_date' => $record->class_date,
            'from_status' => $from,
            'to_status' => $to,
            'remark' => $remark,
            'changed_by' => $actor->id,
        ]);
    }
}
