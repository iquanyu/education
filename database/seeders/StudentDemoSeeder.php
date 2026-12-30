<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 学员演示数据（生产镜像：20 名学员，姓名虚构、手机号演示段，
 * 性别/年级/学校/小区/来源与线上一致）。
 */
class StudentDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('students')) {
            return;
        }

        $this->insertRows('students', $this->production('students'), skip: [
            'status', 'lesson_credit', // 新仓：学员状态由报名推导、课次在 credit 表
        ]);
    }
}
