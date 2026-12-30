<?php

namespace App\Domain\Finishing\Policies;

use App\Models\User;

/**
 * 结课策略：结课与余额处置限 admin/staff（teacher 只读历史）。
 */
class CourseFinishPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function finish(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function manageBalances(User $user): bool
    {
        return $user->canManageOperations();
    }
}
