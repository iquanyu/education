<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 机构业务参数（计费口径，真相源 = docs/计费口径.md）
    |--------------------------------------------------------------------------
    */

    // 购买/补录课次有效期（月）；0 = 永不过期
    'credit_validity_months' => env('EDU_CREDIT_VALIDITY_MONTHS', 12),

    // 月缴计费宽限天数：月末结算时考勤取数窗口延到月末 + N 天
    // （等月末考勤补齐后再月结）
    'installment_month_end_grace_days' => env('EDU_INSTALLMENT_MONTH_END_GRACE_DAYS', 2),

    // 学员健康度：低课时余额阈值
    'health_low_credit' => 3,

    // 健康度考勤回看天数
    'health_attendance_days' => 30,

    // 仪表盘「即将上课」向前看多少天
    'dashboard' => [
        'upcoming_class_days' => 7,

        // 「即将结课」向后看多少天
        'expiring_class_days' => 30,

        // 结课后多少天内仍列入「未续费」提醒
        'unrenewed_days' => 60,
    ],

    // 考试及格线百分比（得分率 ≥ 此值记及格；运行时钳制 1-100）
    'exam_pass_percent' => env('EDU_EXAM_PASS_PERCENT', 60),

    // 待办中心：近 N 天内考试 0 成绩提示录入
    'exam_todo_days' => 45,

];
