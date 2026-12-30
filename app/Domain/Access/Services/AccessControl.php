<?php

namespace App\Domain\Access\Services;

use App\Domain\Access\Data\UserRole;
use App\Models\User;

/**
 * 角色能力矩阵（老仓 User::canAccessAdmin/canManageOperations 的中央化归宿）。
 *
 * 老仓语义（routes/admin.php + AuthorizesTeachingResources）：
 * - 教学可见（canViewTeaching）= admin + staff + teacher —— 可进后台
 * - 运营管理（canManage）= admin + staff —— 写操作与敏感数据
 * - teacher 读写范围按班级收窄（Phase 2 班级落地后接 ScopesTeachingData 等价物）
 */
class AccessControl
{
    /** 后台可见（三角色全量）。 */
    public function canAccessAdmin(User $user): bool
    {
        return $user->roleEnum() !== null;
    }

    /** 运营管理（admin/staff）。 */
    public function canManage(User $user): bool
    {
        $role = $user->roleEnum();

        return $role === UserRole::Admin || $role === UserRole::Staff;
    }

    /** 学员 PII 全量可见（admin/staff）。 */
    public function canViewFullPii(User $user): bool
    {
        $role = $user->roleEnum();

        return $role === UserRole::Admin || $role === UserRole::Staff;
    }

    /** 教学数据可见（含 teacher）。 */
    public function canViewTeaching(User $user): bool
    {
        return $this->canAccessAdmin($user);
    }
}
