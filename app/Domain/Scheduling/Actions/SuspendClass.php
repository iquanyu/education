<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 停课动作（矩阵 §6-F：status=inactive 的唯一写入口之一）。
 *
 * 副作用（同事务）：写开放停课区间 + 班级 status → inactive。
 * 停课期间时段视为释放（ScheduleConflictService 只对 active 生效），
 * 可被其他班级占用——因此复课必须重新做冲突校验（ResumeClass）。
 */
class SuspendClass
{
    /**
     * @param  array{reason?: string|null, started_on?: string|null}  $data
     */
    public function execute(CourseClass $class, User $actor, array $data = []): CourseClassSuspension
    {
        return DB::transaction(function () use ($class, $actor, $data): CourseClassSuspension {
            $class = CourseClass::query()->lockForUpdate()->findOrFail($class->id);

            if ($class->status === ClassStatus::Finished) {
                throw ValidationException::withMessages([
                    'class' => '班级已结课，不能停课',
                ]);
            }

            if ($class->status === ClassStatus::Inactive) {
                throw ValidationException::withMessages([
                    'class' => '班级已在停课中，不能重复停课',
                ]);
            }

            $startedOn = isset($data['started_on']) && $data['started_on'] !== ''
                ? Carbon::parse($data['started_on'])
                : today();

            $suspension = CourseClassSuspension::create([
                'course_class_id' => $class->id,
                'started_on' => $startedOn,
                'reason' => $data['reason'] ?? null,
                'suspended_by' => $actor->id,
            ]);

            $class->update(['status' => ClassStatus::Inactive]);

            return $suspension;
        });
    }
}
