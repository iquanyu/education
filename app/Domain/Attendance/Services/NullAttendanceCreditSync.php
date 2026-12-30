<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Models\AttendanceRecord;

/**
 * 课次账同步的空实现（Phase 4 前占位，见 SyncsAttendanceConsumption 注释）。
 */
class NullAttendanceCreditSync implements SyncsAttendanceConsumption
{
    public function sync(AttendanceRecord $record): void
    {
        // Phase 4 接线：按状态机 §7.1 三口径扣次/冲正
    }
}
