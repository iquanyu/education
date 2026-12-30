<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * 演示数据（education.test 本地环境；生产库 2026-12-30 镜像）。
 *
 * 账号统一密码 password，手机号登录：
 * - 13100000001 admin  管理员（全量可见）
 * - 13100000002 teacher 教师（通用教师账号，受限视图 + PII 打码）
 * - 13100000003 staff  教务（全量可见）
 * - 13100000004 teacher 裕米老师（全部班级授课教师）
 * - 13100000005 teacher 刘老师
 *
 * 数据自线上库脱敏导出：学员姓名虚构、手机号换演示号；
 * 金额/日期/课次/状态保真，原主键保留（FK 关系完整）。
 */
class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(DirectoryDemoSeeder::class);
        $this->call(FacultyDemoSeeder::class);
        $this->call(StudentDemoSeeder::class);
        $this->call(CatalogDemoSeeder::class);
        $this->call(SchedulingDemoSeeder::class);
        $this->call(EnrollmentDemoSeeder::class);
        $this->call(AttendanceDemoSeeder::class);
        $this->call(BillingDemoSeeder::class);
    }
}
