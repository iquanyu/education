<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Course;
use Illuminate\Database\Seeder;

/**
 * 课程演示数据（Catalog 域）。
 *
 * 覆盖目录语义的关键形态：春秋/寒暑两类、绑定年级/通用、
 * 停止招生（is_enrollable=false，仍 active）、已结课（finished，不可逆）。
 */
class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        // [name, description, course_type, grade_type, grade, total_lessons, lesson_duration, lesson_price, is_enrollable, status]
        $courses = [
            ['少儿数学思维一级', '面向小学低年级的思维启蒙课程，覆盖数感、图形与逻辑推理三大模块，游戏化教学。', 'spring_autumn', 'general', null, 36, 90, 120.00, true, 'active'],
            ['奥数思维提高班', '四年级数学资优生专项，专题式推进：数论入门、组合计数、几何模型。', 'spring_autumn', 'specific', '四年级', 36, 90, 150.00, true, 'active'],
            ['大语文阅读与写作', '整本书阅读 + 主题写作双线，兼顾校内同步与文学素养拓展。', 'spring_autumn', 'general', null, 32, 90, 110.00, true, 'active'],
            ['剑桥少儿英语启蒙', 'Pre-A1 Starters 备考路线，自然拼读 + 情景口语，60 分钟小龄友好课制。', 'spring_autumn', 'general', null, 32, 60, 100.00, true, 'active'],
            ['趣味科学实验', '每课一个动手实验，物理化学现象启蒙，材料费含在课时费内。', 'winter_summer', 'general', null, 12, 90, 160.00, true, 'active'],
            ['中国舞考级班（四级）', '北舞中国舞考级四级组合 + 剧目排练，含考前模拟。', 'spring_autumn', 'general', null, 30, 90, 90.00, true, 'active'],
            ['儿童创意美术', '主题创作 + 多材料体验，每期一次户外写生。', 'spring_autumn', 'general', null, 16, 90, 100.00, true, 'active'],
            ['寒假数学思维衔接', '寒假集训：一年级下册思维衔接 + 计算过关训练。', 'winter_summer', 'general', null, 10, 90, 130.00, true, 'active'],
            ['硬笔书法基础', '坐姿握笔规范 + 基础笔画结构。', 'spring_autumn', 'general', null, 20, 60, 80.00, false, 'active'],
            ['素描基础', '石膏几何体到静物写生，美术考级初级路线。', 'spring_autumn', 'general', null, 16, 90, 100.00, false, 'finished'],
        ];

        foreach ($courses as [$name, $desc, $courseType, $gradeType, $grade, $totalLessons, $duration, $price, $enrollable, $status]) {
            $isFinished = $status === 'finished';

            Course::query()->firstOrCreate(
                ['name' => $name],
                [
                    'description' => $desc,
                    'course_type' => $courseType,
                    'grade_type' => $gradeType,
                    'grade' => $grade,
                    'total_lessons' => $totalLessons,
                    'lesson_duration' => $duration,
                    'lesson_price' => $price,
                    'total_price' => number_format($totalLessons * $price, 2, '.', ''),
                    'status' => $status,
                    'is_enrollable' => $enrollable,
                    'start_date' => $isFinished ? '2026-09-06' : null,
                    'end_date' => $isFinished ? '2026-12-20' : null,
                    'remark' => $isFinished ? '2026 秋季学期已结课' : null,
                ],
            );
        }
    }
}
