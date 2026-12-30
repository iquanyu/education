<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 基础数据演示：学校 / 小区 / 教室（生产镜像：嫩江本地）。
 */
class DirectoryDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('schools')) {
            return;
        }

        $this->insertRows('schools', $this->production('schools'));
        $this->insertRows('communities', $this->production('communities'));
        $this->insertRows('classrooms', $this->production('classrooms'));
    }
}
