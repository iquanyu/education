<?php

namespace Database\Seeders;

use App\Domain\Access\Data\UserRole;
use App\Domain\Faculty\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * 教师演示数据（含登录账号）。
 *
 * 账号统一密码 password，手机号登录。
 */
class FacultyDemoSeeder extends Seeder
{
    public function run(): void
    {
        // 后台账号（不挂教师档案）
        $this->ensureUser('13100000001', '王管理', UserRole::Admin, 'admin@kz.test');
        $this->ensureUser('13100000002', '李教务', UserRole::Staff, 'staff@kz.test');

        // 教师账号 + 档案
        $teachers = [
            ['phone' => '13100000003', 'name' => '张明远', 'email' => 'zhang@kz.test', 'title' => '数学思维主讲', 'hourly_rate' => 260.00, 'bio' => '原公立校数学教研组长，10 年一线教学经验，擅长小学奥数思维启蒙。'],
            ['phone' => '13100000004', 'name' => '李清欢', 'email' => 'liqh@kz.test', 'title' => '语文阅读主讲', 'hourly_rate' => 220.00, 'bio' => '中文系硕士，专注大语文与整本书阅读，课堂风格亲和。'],
            ['phone' => '13100000005', 'name' => '王一诺', 'email' => 'wang@kz.test', 'title' => '英语主讲', 'hourly_rate' => 240.00, 'bio' => 'TESOL 认证，原双语学校英语教师，口语课程广受好评。'],
            ['phone' => '13100000006', 'name' => '陈立文', 'email' => 'chen@kz.test', 'title' => '科学实验主讲', 'hourly_rate' => 200.00, 'bio' => '物理系毕业，自制教具达人，课程动手环节占比高。'],
            ['phone' => '13100000007', 'name' => '苏曼', 'email' => 'su@kz.test', 'title' => '舞蹈教师', 'hourly_rate' => 180.00, 'bio' => '北舞进修经历，中国舞考级带队经验 6 年。'],
            ['phone' => '13100000008', 'name' => '刘畅', 'email' => 'liuc@kz.test', 'title' => '美术教师', 'hourly_rate' => 180.00, 'bio' => '美院油画系，儿童创意美术与素描基础双线教学。'],
        ];

        foreach ($teachers as $t) {
            $user = $this->ensureUser($t['phone'], $t['name'], UserRole::Teacher, $t['email']);

            Teacher::query()->firstOrCreate(
                ['phone' => $t['phone']],
                [
                    'user_id' => $user->id,
                    'name' => $t['name'],
                    'phone' => $t['phone'],
                    'email' => $t['email'],
                    'title' => $t['title'],
                    'hourly_rate' => $t['hourly_rate'],
                    'bio' => $t['bio'],
                    'status' => 'active',
                ],
            );
        }

        // 离职教师（无登录账号）
        Teacher::query()->firstOrCreate(
            ['phone' => '13100000009'],
            [
                'user_id' => null,
                'name' => '赵冬雷',
                'phone' => '13100000009',
                'email' => null,
                'title' => '书法教师',
                'hourly_rate' => 160.00,
                'bio' => '已离职，历史班级已结课。',
                'status' => 'inactive',
            ],
        );
    }

    private function ensureUser(string $phone, string $name, UserRole $role, ?string $email = null): User
    {
        return User::query()->firstOrCreate(
            ['phone' => $phone],
            [
                'name' => $name,
                'email' => $email,
                'role' => $role->value,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );
    }
}
