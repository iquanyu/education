<?php

namespace App\Domain\Access\Data;

/**
 * PII 标记（engineering.md §3 DTO-PII 规则）。
 *
 * DTO 属性声明敏感字段，序列化时按当前用户角色统一脱敏；
 * 默认 teacher 打码、admin/staff 全量可见，域内可覆写规则。
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Sensitive
{
    /**
     * @param  list<UserRole>  $visibleTo  可见全量的角色；默认 [Admin, Staff]
     */
    public function __construct(
        public array $visibleTo = [UserRole::Admin, UserRole::Staff],
    ) {}

    /**
     * 当前角色是否可见全量。
     */
    public function visible(UserRole $role): bool
    {
        return in_array($role, $this->visibleTo, true);
    }
}
