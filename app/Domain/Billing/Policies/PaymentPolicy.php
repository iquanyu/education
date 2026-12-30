<?php

namespace App\Domain\Billing\Policies;

use App\Models\User;

/**
 * 缴费单策略（老仓 PaymentPolicy 语义：读写均限 admin/staff；
 * teacher 的本班学员计费摘要走独立只读口径，随欠费名单页接线）。
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function view(User $user, object $payment): bool
    {
        return $user->canManageOperations();
    }

    public function create(User $user): bool
    {
        return $user->canManageOperations();
    }

    public function update(User $user, object $payment): bool
    {
        return $user->canManageOperations();
    }

    public function delete(User $user, object $payment): bool
    {
        return $user->canManageOperations();
    }
}
