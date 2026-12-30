<?php

namespace App\Domain\Faculty\Services;

use App\Domain\Access\Data\UserRole;
use App\Domain\Faculty\Models\Teacher;
use App\Models\User;
use App\Support\AssertTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 教师写侧（老仓 TeacherService 收编：档案 CRUD + 登录账号联动）。
 */
class TeacherService
{
    /** 状态跃迁白名单（矩阵 §6：不引状态机库）。 */
    private const ALLOWED_TRANSITIONS = [
        'active->inactive',
        'inactive->active',
    ];

    /**
     * 创建教师（可选同步开通 teacher 登录账号）。
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Teacher
    {
        return DB::transaction(function () use ($data) {
            $createLogin = (bool) ($data['create_login'] ?? false);
            $password = $data['login_password'] ?? 'password';

            unset($data['create_login'], $data['login_password'], $data['login_password_confirmation']);

            if ($createLogin) {
                $user = User::create([
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'],
                    'password' => Hash::make($password),
                    'role' => UserRole::Teacher->value,
                ]);

                $data['user_id'] = $user->id;
            }

            return Teacher::create($data);
        });
    }

    /**
     * 更新教师（档案 + 已绑账号同步 name/phone/email + 可选重置密码）。
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Teacher $teacher, array $data): Teacher
    {
        return DB::transaction(function () use ($teacher, $data) {
            $loginPassword = $data['login_password'] ?? null;

            unset($data['create_login'], $data['login_password'], $data['login_password_confirmation']);

            if ($teacher->user_id !== null) {
                /** @var User $user */
                $user = User::query()->findOrFail($teacher->user_id);
                $user->fill([
                    'name' => $data['name'],
                    'phone' => $data['phone'] ?? $user->phone,
                    'email' => $data['email'] ?? $user->email,
                ]);

                if (filled($loginPassword)) {
                    $user->password = Hash::make($loginPassword);
                }

                $user->save();
            }

            // 状态跃迁守卫（仅当状态变化时校验）
            if (isset($data['status']) && $data['status'] !== $teacher->status->value) {
                AssertTransition::assert(
                    self::ALLOWED_TRANSITIONS,
                    $teacher->status,
                    $data['status'],
                );
            }

            $teacher->update($data);

            return $teacher;
        });
    }

    /**
     * 删除保护：教师名下有班级不可删（Phase 2 班级落地后接线）。
     */
    public function delete(Teacher $teacher): void
    {
        // Phase 2 接线：if ($teacher->classes()->exists()) throw ...
        DB::transaction(fn () => $teacher->delete());
    }

    /**
     * 验证规则。
     *
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^1[3-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'bio' => ['nullable', 'string'],
            'status' => ['required', 'in:active,inactive'],
            'create_login' => ['nullable', 'boolean'],
            'login_password' => ['nullable', 'string', 'min:6'],
            'login_password_confirmation' => ['nullable', 'same:login_password'],
        ];
    }

    /**
     * 登录账号字段要求：create_login 时 phone 必填且未被占用。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeLoginFields(array $data, ?Teacher $teacher = null): array
    {
        if (! empty($data['create_login']) && ($teacher?->user_id === null)) {
            if (empty($data['phone'])) {
                throw ValidationException::withMessages([
                    'phone' => '开通登录账号需要手机号',
                ]);
            }

            if (User::query()->where('phone', $data['phone'])->exists()) {
                throw ValidationException::withMessages([
                    'phone' => '该手机号已有登录账号',
                ]);
            }
        }

        return $data;
    }
}
