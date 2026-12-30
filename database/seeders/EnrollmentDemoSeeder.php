<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 报名演示数据（生产镜像：20 条报名——在读已缴/欠费/待缴/已结课）。
 */
class EnrollmentDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('enrollments')) {
            return;
        }

        $this->insertRows('enrollments', $this->production('enrollments'));
    }
}
