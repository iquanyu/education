<?php

namespace App\Domain\Scheduling\Services;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Scheduling\Data\ClassStatus;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 班级写侧（老仓 ClassPersistenceService + CourseWriteGuard 合并）。
 *
 * 守卫：
 * - 只有目录可见课程才能建班（矩阵 #16：is_enrollable=false 不建新班，finished 拒绝）；
 * - 编辑已有班级不受课程目录开关影响（停止招生的课照常交付，§6-J 显式契约）；
 * - 排课日期统一 class_dates json 落库，保存前跑教师/教室冲突校验。
 */
class ClassService
{
    public function __construct(
        protected ScheduleService $schedule,
        protected ScheduleConflictService $conflicts,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CourseClass
    {
        return DB::transaction(function () use ($data): CourseClass {
            $course = Course::query()->findOrFail((int) $data['course_id']);

            if ($course->status === CourseStatus::Finished) {
                throw ValidationException::withMessages([
                    'course_id' => '课程已结课，不能再创建班级',
                ]);
            }

            if (! $course->is_enrollable) {
                throw ValidationException::withMessages([
                    'course_id' => '课程已停止招生，不能再创建班级',
                ]);
            }

            $dates = $this->resolveDates($data);
            $this->assertDatesPresent($data, $dates);
            $this->conflicts->assertNoConflicts($data, $dates);

            return CourseClass::create([
                ...$this->classAttributes($data, $dates),
                'status' => ClassStatus::Active,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CourseClass $class, array $data): CourseClass
    {
        DB::transaction(function () use ($class, $data): void {
            // 排课写入守卫（矩阵清单 #2/§2 行 61）：停课/结课班级排课只读——
            // 停课班需先复课（复课动作会重检冲突），结课班是历史档案
            if ($class->status === ClassStatus::Inactive) {
                throw ValidationException::withMessages([
                    'class' => '班级停课中，排课信息只读；请先复课再编辑',
                ]);
            }

            if ($class->status === ClassStatus::Finished) {
                throw ValidationException::withMessages([
                    'class' => '班级已结课，只能查看历史，不能编辑',
                ]);
            }

            // 课程不可换（班级归属是历史事实；换课程走转班/结课流程）
            $data['course_id'] = $class->course_id;

            $dates = $this->resolveDates($data);
            $this->assertDatesPresent($data, $dates);
            $this->conflicts->assertNoConflicts($data, $dates, $class->id);

            $class->update($this->classAttributes($data, $dates));
        });

        return $class;
    }

    /**
     * 删除保护：有报名（含历史）或已结课的班级拒删——报名是交付历史载体。
     */
    public function delete(CourseClass $class): void
    {
        DB::transaction(function () use ($class): void {
            if ($class->status === ClassStatus::Finished) {
                throw ValidationException::withMessages([
                    'class' => '班级已结课，只能查看历史，不能删除',
                ]);
            }

            if ($class->enrollments()->exists()) {
                throw ValidationException::withMessages([
                    'class' => '班级已有学员报名记录，不能删除',
                ]);
            }

            $class->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $dates
     * @return array<string, mixed>
     */
    private function classAttributes(array $data, array $dates): array
    {
        return [
            'course_id' => (int) $data['course_id'],
            'teacher_id' => $data['teacher_id'] ?? null,
            'name' => $data['name'],
            'classroom_id' => $data['classroom_id'] ?? null,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'max_students' => (int) ($data['max_students'] ?? 0),
            'class_dates' => $dates,
            'excluded_dates' => $this->schedule->normalizeDates($data['excluded_dates'] ?? []),
            'remark' => $data['remark'] ?? null,
        ];
    }

    /**
     * 零课次守卫（老仓 ClassPersistenceService/ClassRescheduleService 口径）：
     * 无排课日期的班级无法点名/计费/结课，创建与编辑一律阻断。
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $dates
     */
    private function assertDatesPresent(array $data, array $dates): void
    {
        if ($dates !== []) {
            return;
        }

        throw ValidationException::withMessages([
            'class_dates' => empty($data['weekdays'])
                ? '请至少选择一个上课日期'
                : '按当前规则无法生成上课日期，请检查排除日与目标课次',
        ]);
    }

    /**
     * 解析上课日期：周几生成 + 手选加 date + 排除日。
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function resolveDates(array $data): array
    {
        $extra = $this->schedule->normalizeDates($data['extra_dates'] ?? []);
        $excluded = $this->schedule->normalizeDates($data['excluded_dates'] ?? []);

        if (! empty($data['weekdays'])) {
            return $this->schedule->generateByWeekdays(
                $data['start_from'],
                array_values(array_map('intval', $data['weekdays'])),
                weeks: isset($data['weeks']) ? (int) $data['weeks'] : null,
                targetLessons: isset($data['target_lessons']) ? (int) $data['target_lessons'] : null,
                extraDates: $extra,
                cancelDates: $excluded,
            );
        }

        // 纯手选日期
        return $this->schedule->normalizeDates($extra, $excluded);
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'name' => ['required', 'string', 'max:100'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'max_students' => ['required', 'integer', 'min:0', 'max:200'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'start_from' => ['required_with:weekdays', 'nullable', 'date'],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:52'],
            'target_lessons' => ['nullable', 'integer', 'min:1', 'max:500'],
            'extra_dates' => ['nullable', 'array'],
            'extra_dates.*' => ['date'],
            'excluded_dates' => ['nullable', 'array'],
            'excluded_dates.*' => ['date'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * 验证字段中文名——班级表单的 name 是班级名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'course_id' => '课程',
            'teacher_id' => '教师',
            'name' => '班级名称',
            'classroom_id' => '教室',
            'start_time' => '上课时间',
            'end_time' => '下课时间',
            'max_students' => '班级容量',
            'weekdays' => '上课日',
            'weekdays.*' => '上课日',
            'start_from' => '排期起始日期',
            'weeks' => '持续周数',
            'target_lessons' => '目标课次',
            'extra_dates' => '追加日期',
            'extra_dates.*' => '追加日期',
            'excluded_dates' => '排除日期',
            'excluded_dates.*' => '排除日期',
            'remark' => '备注',
        ];
    }
}
