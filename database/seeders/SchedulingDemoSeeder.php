<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Faculty\Models\Teacher;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Scheduling\Models\CourseClassSuspension;
use App\Domain\Scheduling\Services\ScheduleService;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * 班级演示数据（Scheduling 域）。
 *
 * 11 个班级覆盖关键形态：在读多班、停课中（开放区间）、
 * 含历史停课（已复课）、已结课、寒假集训（未来开课）。
 * 排课经 ScheduleService 生成，时段互不冲突（教师/教室均错开）。
 */
class SchedulingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $teachers = Teacher::query()->pluck('id', 'name');
        $classrooms = Classroom::query()->pluck('id', 'name');
        $admin = User::query()->where('phone', '13100000001')->first();
        $staff = User::query()->where('phone', '13100000002')->first();
        $schedule = app(ScheduleService::class);

        // [course, name, teacher, classroom, weekday(s), start, end, from, weeks|targetLessons, maxStudents, status]
        $classes = [
            ['少儿数学思维一级', '周六上午班', '张明远', 'A101', [6], '09:00', '10:30', '2026-11-07', 12, 10, 'active'],
            ['少儿数学思维一级', '周三晚间班', '张明远', 'A102', [3], '18:30', '20:00', '2026-11-04', 12, 10, 'active'],
            ['奥数思维提高班', '周六上午班', '张明远', 'B201', [6], '10:40', '12:10', '2026-11-07', 12, 12, 'active'],
            ['大语文阅读与写作', '周六下午班', '李清欢', 'A101', [6], '14:00', '15:30', '2026-11-07', 12, 12, 'inactive'],
            ['大语文阅读与写作', '周日下午班', '李清欢', 'A102', [0], '14:00', '15:30', '2026-11-08', 12, 12, 'active'],
            ['剑桥少儿英语启蒙', '周五晚间班', '王一诺', 'A102', [5], '18:30', '20:00', '2026-11-06', 12, 10, 'active'],
            ['趣味科学实验', '周六下午班', '陈立文', 'B202', [6], '13:30', '15:00', '2026-11-07', 12, 16, 'active'],
            ['中国舞考级班（四级）', '周六上午班', '苏曼', 'C301 舞蹈房', [6], '10:00', '11:30', '2026-11-07', 12, 16, 'active'],
            ['儿童创意美术', '周日上午班', '刘畅', 'C302 美术室', [0], '10:00', '11:30', '2026-11-08', 12, 14, 'active'],
            ['素描基础', '秋季周日班', '刘畅', 'C302 美术室', [0], '15:40', '17:10', '2026-09-06', 15, 14, 'finished'],
            ['寒假数学思维衔接', '寒假集训班', '张明远', 'A101', [1, 2, 3, 4, 5], '09:00', '10:30', '2027-01-18', 10, 12, 'active'],
        ];

        $courses = Course::query()->pluck('id', 'name');

        foreach ($classes as [$courseName, $name, $teacherName, $classroomName, $weekdays, $start, $end, $from, $lessons, $max, $status]) {
            $dates = $schedule->generateByWeekdays(
                $from,
                $weekdays,
                weeks: count($weekdays) === 1 ? $lessons : null,
                targetLessons: count($weekdays) === 1 ? null : $lessons,
            );

            $class = CourseClass::query()->firstOrCreate(
                ['course_id' => $courses[$courseName], 'name' => $name],
                [
                    'teacher_id' => $teachers[$teacherName],
                    'classroom_id' => $classrooms[$classroomName],
                    'start_time' => $start,
                    'end_time' => $end,
                    'max_students' => $max,
                    'class_dates' => $dates,
                    'status' => $status,
                ],
            );
        }

        // 停课区间（事实表；对应班级 status 由区间派生）
        $suspensions = [
            // 停课中：开放区间
            [
                'course' => '大语文阅读与写作', 'name' => '周六下午班',
                'started_on' => '2026-12-26', 'ended_on' => null,
                'reason' => '李老师家中有事，课程临时暂停，复课时间另行通知',
                'suspended_by' => $admin?->id, 'resumed_by' => null,
            ],
            // 历史停课：已复课（复课日 12-13，区间止于前一天）
            [
                'course' => '大语文阅读与写作', 'name' => '周日下午班',
                'started_on' => '2026-12-05', 'ended_on' => '2026-12-12',
                'reason' => '教师外出参加教研培训',
                'suspended_by' => $admin?->id, 'resumed_by' => $staff?->id,
            ],
        ];

        foreach ($suspensions as $s) {
            $class = CourseClass::query()
                ->where('course_id', $courses[$s['course']])
                ->where('name', $s['name'])
                ->firstOrFail();

            CourseClassSuspension::query()->firstOrCreate(
                ['course_class_id' => $class->id, 'started_on' => $s['started_on']],
                [
                    'ended_on' => $s['ended_on'],
                    'reason' => $s['reason'],
                    'suspended_by' => $s['suspended_by'],
                    'resumed_by' => $s['resumed_by'],
                ],
            );
        }
    }
}
