<?php

namespace App\Domain\Access\Services;

use App\Domain\Access\Data\PhoneMask;
use App\Domain\Access\Data\Sensitive;
use App\Models\User;
use BackedEnum;
use Illuminate\Support\Collection;
use ReflectionClass;
use UnitEnum;

/**
 * DTO 投影中央脱敏（engineering.md §3）。
 *
 * 域 Query 返回带 #[Sensitive] 标记的 DTO；序列化前统一过本服务，
 * 按当前用户角色脱敏，Controller 永不手写掩码。
 *
 * 规则：
 * - 手机号属性（string 且属性名以 phone 结尾）默认 PhoneMask::mask
 * - 其它敏感字段默认置 null
 */
class DtoRedactor
{
    /**
     * 单对象脱敏（类型保持）。
     *
     * @template T of object
     *
     * @param  T  $dto
     * @return T
     */
    public function redact(object $dto, User $viewer): object
    {
        return $this->redactObject($dto, $viewer);
    }

    /**
     * 集合批量脱敏。
     *
     * @template T of object
     *
     * @param  Collection<int, T>  $dtos
     * @return Collection<int, T>
     */
    public function redactAll(Collection $dtos, User $viewer): Collection
    {
        if ($this->fullyVisible($viewer)) {
            return $dtos;
        }

        return $dtos->map(fn (object $dto) => $this->redactObject($dto, $viewer));
    }

    /**
     * 当前用户是否可见全量（不脱敏）。
     */
    public function fullyVisible(User $viewer): bool
    {
        $role = $viewer->roleEnum();

        return $role !== null && $role->visibleFullPii();
    }

    /**
     * @template T of object
     *
     * @param  T  $dto
     * @return T
     */
    private function redactObject(object $dto, User $viewer): object
    {
        if ($this->fullyVisible($viewer)) {
            return $dto;
        }

        $class = new ReflectionClass($dto);

        foreach ($class->getProperties() as $property) {
            $attributes = $property->getAttributes(Sensitive::class);

            if ($attributes === []) {
                continue;
            }

            /** @var Sensitive $sensitive */
            $sensitive = $attributes[0]->newInstance();

            $role = $viewer->roleEnum();

            if ($role !== null && $sensitive->visible($role)) {
                continue;
            }

            $property->setAccessible(true);
            $property->setValue(
                $dto,
                $this->redactValue($property->getName(), $property->getValue($dto)),
            );
        }

        return $dto;
    }

    private function redactValue(string $name, mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum, $value instanceof UnitEnum => $value,
            str_ends_with(strtolower($name), 'phone') && is_string($value) => PhoneMask::mask($value),
            is_scalar($value) => null,
            default => $value,
        };
    }
}
