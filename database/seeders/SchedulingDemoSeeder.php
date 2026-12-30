<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 班级演示数据（生产镜像：大拇指作文 5 个班，真实上课日期 2026-09 ~ 2027-01）。
 */
class SchedulingDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('course_classes')) {
            return;
        }

        $now = now();

        foreach ($this->production('course_classes') as $row) {
            DB::table('course_classes')->insert([
                'id' => $row['id'],
                'course_id' => $row['course_id'],
                'teacher_id' => $row['teacher_id'],
                'name' => $row['name'],
                'classroom_id' => $row['classroom_id'],
                'start_time' => $row['start_time'],
                'end_time' => $row['end_time'],
                'max_students' => $row['max_students'],
                'class_dates' => json_encode($row['class_dates'], JSON_UNESCAPED_SLASHES),
                'status' => $row['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
