<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 课程演示数据（生产镜像：179期大拇指作文阅读）+
 * 两个仅目录形态演示课程（停止招生 / 已结课，无班级学员）。
 */
class CatalogDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('courses')) {
            return;
        }

        $this->insertRows('courses', $this->production('courses'));

        $now = now();

        // 目录形态覆盖：停止招生（仍 active）与已结课（不可逆）
        DB::table('courses')->insert([
            'id' => 2,
            'name' => '硬笔书法基础',
            'description' => '坐姿握笔规范 + 基础笔画结构。',
            'course_type' => 'spring_autumn',
            'grade_type' => 'general',
            'total_lessons' => 20,
            'lesson_duration' => 60,
            'lesson_price' => 80,
            'total_price' => 1600,
            'status' => 'active',
            'is_enrollable' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('courses')->insert([
            'id' => 3,
            'name' => '素描基础',
            'description' => '石膏几何体到静物写生，美术考级初级路线。',
            'course_type' => 'spring_autumn',
            'grade_type' => 'general',
            'total_lessons' => 16,
            'lesson_duration' => 90,
            'lesson_price' => 100,
            'total_price' => 1600,
            'status' => 'finished',
            'is_enrollable' => false,
            'start_date' => '2026-09-06',
            'end_date' => '2026-12-20',
            'remark' => '2026 秋季学期已结课',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
