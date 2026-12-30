<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 后台账号 + 教师档案（生产镜像：5 账号 4 教师）。
 *
 * 账号统一密码 password，手机号演示段登录：
 * - 13100000001 admin  管理员（全量可见）
 * - 13100000002 teacher 教师（通用教师账号，受限视图 + PII 打码）
 * - 13100000003 staff  教务（全量可见）
 * - 13100000004 teacher 裕米老师（全部班级授课教师）
 * - 13100000005 teacher 刘老师
 */
class FacultyDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('users')) {
            return;
        }

        $now = now();

        foreach ($this->production('users') as $row) {
            DB::table('users')->insert([
                'id' => $row['id'],
                'name' => $row['name'],
                'phone' => $row['phone'],
                'email' => $row['email'] ?? "demo{$row['id']}@kz.test",
                'role' => $row['role'],
                'password' => Hash::make('password'),
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->insertRows('teachers', $this->production('teachers'));
    }
}
