<?php

namespace App\Domain\Finishing\Policies;

use App\Models\User;

/**
 * 学员结课策略：档案动作限 admin/staff（teacher 只读）。
 */
class StudentFinishPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function finish(User $user): bool
    {
        return $user->canManageOperations();
    }
}
