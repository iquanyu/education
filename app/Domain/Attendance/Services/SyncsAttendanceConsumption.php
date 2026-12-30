<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Models\AttendanceRecord;

/**
 * 考勤 → 课次账同步接口（Phase 4 接线点）。
 *
 * 老仓 syncAttendanceConsumption 的四个调用点（点名保存、补课安排/完成/取消）
 * 在写事务内经此接口触发扣次/冲正：
 * - present / 补入班 makeup → 扣 1 课次；
 * - leave / 原班展示 makeup → 不扣（此前已扣则记冲正流水）。
 *
 * Phase 3 绑定 NullAttendanceCreditSync（考勤事实先行，课次账未建）；
 * Phase 4 计费域落地后重绑真实实现（CreditLedgerWriter）——
 * 与 Phase 2「class_transfers 跨课程余额预留点」同一模式。
 */
interface SyncsAttendanceConsumption
{
    public function sync(AttendanceRecord $record): void;
}
