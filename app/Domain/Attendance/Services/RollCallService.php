<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Data\AttendanceStatus;
use App\Domain\Attendance\Data\MakeupStatus;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Models\AttendanceRecordHistory;
use App\Domain\Attendance\Models\MakeupClass;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Enrollment\Query\AttendanceRosterQuery;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 点名写侧（老仓 AttendanceService::saveClassAttendances 移植）。
 *
 * 守卫（全部 ValidationException，纪律 #5）：
 * - 课程已结课 / 班级停课（状态或开放停课区间覆盖该日期）拒写；
 * - 日期必须 ∈ class_dates、≤ 今天、≥ 补录窗口下限；
 * - 学员须为该日期在读（active 报名且 enrolled_at ≤ 日期）；
 * - 补课访客（本班为补入班）拒绝直接点名；
 * - 锁定守卫：该学员该日期已有 pending/completed 补课时只允许对应状态。
 *
 * 副作用（同一事务）：幂等 upsert 记录 + 状态变更留痕（histories）
 * + 课次账同步钩子（Phase 4 接线，见 SyncsAttendanceConsumption）。
 */
class RollCallService
{
    public function __construct(
        protected AttendanceRosterQuery $roster,
        protected SyncsAttendanceConsumption $creditSync,
    ) {}

    /**
     * 点名校验规则（手选状态仅 present/leave；makeup 只能经补课流程写入）。
     *
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(): array
    {
        return [
            'course_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'class_date' => ['required', 'date'],
            'attendances' => ['required', 'array'],
            'attendances.*.status' => ['required', Rule::in(['present', 'leave'])],
            'attendances.*.remark' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, AttendanceRecord>
     */
    public function save(CourseClass $class, User $actor, array $data): array
    {
        $validated = Validator::validate($data, self::rules());

        return DB::transaction(function () use ($class, $actor, $validated): array {
            $class = CourseClass::query()->lockForUpdate()->findOrFail($class->id);
            $date = Carbon::parse($validated['class_date'])->startOfDay();

            $this->assertWritable($class, $date);

            $saved = [];

            foreach ($validated['attendances'] as $studentId => $entry) {
                $studentId = (int) $studentId;
                $status = AttendanceStatus::from($entry['status']);
                $remark = $entry['remark'] ?? null;

                $this->assertStudentMarkable($class, $studentId, $date, $status);

                $saved[] = $this->upsertRecord($class, $studentId, $date, $status, $remark, $actor);
            }

            return $saved;
        });
    }

    /**
     * 写入守卫：课程结课 / 班级停课 / 日期合法性（老仓守卫 + 矩阵清单 #7）。
     */
    protected function assertWritable(CourseClass $class, Carbon $date): void
    {
        if ($class->course->status === CourseStatus::Finished) {
            throw ValidationException::withMessages([
                'course_class_id' => '课程已结课，考勤只读',
            ]);
        }

        if ($class->status === ClassStatus::Finished) {
            throw ValidationException::withMessages([
                'course_class_id' => '班级已结课，考勤只读',
            ]);
        }

        if ($class->status === ClassStatus::Inactive) {
            throw ValidationException::withMessages([
                'course_class_id' => '班级停课中，不能点名（矩阵清单 #7：停课班禁点名）',
            ]);
        }

        // 复课后的历史停课区间：区间内的课次只读（老仓无此行为——新仓矩阵 #7 新增）
        $covered = $class->suspensions()
            ->get()
            ->contains(fn ($s) => $s->covers($date));

        if ($covered) {
            throw ValidationException::withMessages([
                'course_class_id' => '该日期在停课区间内，课次只读（不计漏点名、不可补登）',
            ]);
        }

        if (! in_array($date->toDateString(), $class->class_dates ?? [], true)) {
            throw ValidationException::withMessages([
                'class_date' => '该日期不是本班级的上课日',
            ]);
        }

        if ($date->isFuture()) {
            throw ValidationException::withMessages([
                'class_date' => '不能为未来日期点名',
            ]);
        }

        $earliest = today()->subDays((int) config('attendance.backfill_days'));
        if ($date->lt($earliest)) {
            $days = config('attendance.backfill_days');
            throw ValidationException::withMessages([
                'class_date' => "仅允许补打最近 {$days} 天内的上课日",
            ]);
        }
    }

    /**
     * 学员守卫：在读判定 + 补课访客拒绝 + 补课锁定状态。
     */
    protected function assertStudentMarkable(CourseClass $class, int $studentId, Carbon $date, AttendanceStatus $status): void
    {
        if (! $this->roster->isActiveOnDate($class, $studentId, $date)) {
            throw ValidationException::withMessages([
                'attendances' => '名单中有学员在该日期不在读（报名前或未报名）',
            ]);
        }

        // 本班为补入班：该学员该日期是补课访客，只能经补课完成动作写入
        $visitor = MakeupClass::query()
            ->where('makeup_class_id', $class->id)
            ->onMakeupDate($date)
            ->where('student_id', $studentId)
            ->whereIn('status', [MakeupStatus::Pending, MakeupStatus::Completed])
            ->exists();

        if ($visitor) {
            throw ValidationException::withMessages([
                'attendances' => '补课访客不能直接点名，请在原班完成补课流程',
            ]);
        }

        // 本班为原班：已有补课安排时锁定状态
        $lock = MakeupClass::query()
            ->where('original_class_id', $class->id)
            ->onOriginalDate($date)
            ->where('student_id', $studentId)
            ->whereIn('status', [MakeupStatus::Pending, MakeupStatus::Completed])
            ->first();

        if ($lock !== null) {
            $expected = $lock->status === MakeupStatus::Pending
                ? AttendanceStatus::Leave
                : AttendanceStatus::Makeup;

            if ($status !== $expected) {
                $label = $lock->status === MakeupStatus::Pending
                    ? '已安排同日补课（待完成），只能请假'
                    : '已完成补课，状态锁定为补课';

                throw ValidationException::withMessages([
                    'attendances' => "该学员当日{$label}，不能直接修改",
                ]);
            }
        }
    }

    /**
     * 幂等 upsert（唯一键 student×class×date）+ 留痕 + 课次账钩子。
     */
    protected function upsertRecord(
        CourseClass $class,
        int $studentId,
        Carbon $date,
        AttendanceStatus $status,
        ?string $remark,
        User $actor,
    ): AttendanceRecord {
        // 半开区间取当日记录（见 AttendanceRecord::scopeOnDate 注释）
        $record = AttendanceRecord::query()
            ->where('student_id', $studentId)
            ->where('course_class_id', $class->id)
            ->onDate($date)
            ->lockForUpdate()
            ->first();

        $previous = $record?->status;

        if ($record === null) {
            $record = AttendanceRecord::create([
                'student_id' => $studentId,
                'course_class_id' => $class->id,
                'class_date' => $date,
                'status' => $status,
                'check_in_time' => $status === AttendanceStatus::Present ? now()->format('H:i:s') : null,
                'remark' => $remark,
            ]);

            $this->logStatusChange($record, null, $status, $remark, $actor);
        } else {
            $record->update([
                'status' => $status,
                'check_in_time' => $status === AttendanceStatus::Present
                    ? ($record->check_in_time ?? now()->format('H:i:s'))
                    : null,
                'remark' => $remark,
            ]);

            if ($previous !== $status) {
                $this->logStatusChange($record, $previous, $status, $remark, $actor);
            }
        }

        // 课次账同步（Phase 4 接线点：现状为 Null 实现）
        $this->creditSync->sync($record);

        return $record;
    }

    protected function logStatusChange(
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
