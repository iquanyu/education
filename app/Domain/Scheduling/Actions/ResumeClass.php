<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Domain\Scheduling\Services\ScheduleConflictService;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 复课动作（矩阵清单 #8：复课 = 重新申请时段资源，不是恢复标志位）。
 *
 * 停课期间时段已释放、可能被其他班级占用，复课前必须对剩余课表
 * （复课日当天及以后的 class_dates）重跑教师/教室冲突校验，冲突硬阻断。
 * 副作用（同事务）：关闭开放区间（ended_on = 复课日前一天）+ status → active。
 */
class ResumeClass
{
    public function __construct(
        protected ScheduleConflictService $conflicts,
    ) {}

    /**
     * @param  array{resumed_on?: string|null}  $data
     */
    public function execute(CourseClass $class, User $actor, array $data = []): CourseClass
    {
        return DB::transaction(function () use ($class, $actor, $data): CourseClass {
            $class = CourseClass::query()->lockForUpdate()->findOrFail($class->id);

            if ($class->status !== ClassStatus::Inactive) {
                throw ValidationException::withMessages([
                    'class' => '班级不在停课中，无需复课',
                ]);
            }

            $suspension = CourseClassSuspension::query()
                ->open()
                ->where('course_class_id', $class->id)
                ->lockForUpdate()
                ->first();

            if ($suspension === null) {
                throw ValidationException::withMessages([
                    'class' => '停课区间数据缺失（status=inactive 但无开放区间），请检查数据一致性',
                ]);
            }

            $resumedOn = isset($data['resumed_on']) && $data['resumed_on'] !== ''
                ? Carbon::parse($data['resumed_on'])
                : today();

            if ($resumedOn->lessThan($suspension->started_on)) {
                throw ValidationException::withMessages([
                    'resumed_on' => '复课日期不能早于停课开始日期',
                ]);
            }

            // 剩余课表：复课日当天及以后的上课日期（矩阵清单 #8 冲突重检范围）
            $remainingDates = array_values(array_filter(
                $class->class_dates ?? [],
                fn (string $date) => $date >= $resumedOn->toDateString(),
            ));

            $conflictList = $this->conflicts->findConflicts(
                $class->teacher_id !== null ? (int) $class->teacher_id : null,
                $class->classroom_id !== null ? (int) $class->classroom_id : null,
                $class->start_time,
                $class->end_time,
                $remainingDates,
                $class->id,
            );

            if ($conflictList !== []) {
                $messages = Collection::make($conflictList)
                    ->pluck('message')
                    ->unique()
                    ->take(5)
                    ->implode('；');

                throw ValidationException::withMessages([
                    'class' => "复课冲突（停课期间时段已被占用）：{$messages}。请先调整排课或改用其他教师/教室",
                ]);
            }

            $suspension->update([
                'ended_on' => $resumedOn->copy()->subDay(),
                'resumed_by' => $actor->id,
            ]);

            $class->update(['status' => ClassStatus::Active]);

            return $class;
        });
    }
}
