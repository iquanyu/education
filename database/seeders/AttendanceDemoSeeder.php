<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 考勤演示数据（生产镜像：609 条点名记录 441 出勤/156 请假/12 补课 +
 * 326 条状态变更历史 + 6 条补课登记）。
 */
class AttendanceDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('attendance_records')) {
            return;
        }

        $this->insertRows('attendance_records', $this->production('attendance_records'));
        $this->insertRows('attendance_record_histories', $this->production('attendance_record_histories'));
        $this->insertRows('makeup_classes', $this->production('makeup_classes'));
    }
}
