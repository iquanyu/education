<?php

namespace App\Domain\Attendance\Data;

/**
 * 考勤状态（矩阵实体 10）。
 *
 * 事实采集三值 + 无记录 = 漏点名（/attendance/gaps 双栏查询）。
 * 无 absent 是有意设计（矩阵 §6-C）：缺席与漏点名业务后果等价；
 * makeup 只能经补课流程写入，点名手选仅 present/leave。
 */
enum AttendanceStatus: string
{
    case Present = 'present';
    case Leave = 'leave';
    case Makeup = 'makeup';

    public function label(): string
    {
        return match ($this) {
            self::Present => '出勤',
            self::Leave => '请假',
            self::Makeup => '补课',
        };
    }
}
