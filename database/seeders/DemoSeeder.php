<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * 演示数据（education.test 本地环境）。
 *
 * 账号统一密码 password，手机号登录：
 * - 13100000001 admin  王管理（管理员，全量可见）
 * - 13100000002 staff  李教务（教务，全量可见）
 * - 13100000003 teacher 张老师（教师，受限视图 + PII 打码）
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
    }
}
