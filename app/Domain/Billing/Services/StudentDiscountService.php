<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Data\DiscountType;
use App\Domain\Billing\Models\StudentDiscount;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * 学员个人优惠写侧（CRUD；压倒公共规则，缴费向导自动带出）。
 *
 * 班级专属优先于学员全局（findActiveStudentDiscount）；
 * 学员可有多条，但同时只生效一条（班级专属 > 学员全局）。
 */
class StudentDiscountService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $rows = StudentDiscount::query()
            ->with(['student:id,name', 'courseClass:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(function (StudentDiscount $discount): array {
                return [
                    'id' => (int) $discount->id,
                    'student_id' => (int) $discount->student_id,
                    'student_name' => $discount->student->name ?? "##{$discount->student_id}",
                    'course_class_id' => $discount->course_class_id !== null ? (int) $discount->course_class_id : null,
                    'class_name' => $discount->courseClass?->name,
                    'discount_type' => $discount->discount_type,
                    'discount_type_label' => DiscountType::from($discount->discount_type)->label(),
                    'discount_value' => (float) $discount->discount_value,
                    'discount_note' => $discount->discount_note,
                    'start_date' => $discount->start_date?->toDateString(),
                    'end_date' => $discount->end_date?->toDateString(),
                    'is_active' => (bool) $discount->is_active,
                ];
            })
            ->all();

        return array_values($rows);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function store(array $validated): StudentDiscount
    {
        $this->assertStudentExists((int) $validated['student_id']);
        $this->assertClassIfExists($validated['course_class_id'] ?? null);
        $this->assertNoConflict(
            (int) $validated['student_id'],
            $validated['course_class_id'] ?? null,
        );

        return StudentDiscount::query()->create($this->normalize($validated));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function update(StudentDiscount $discount, array $validated): StudentDiscount
    {
        $this->assertStudentExists((int) $validated['student_id']);
        $this->assertClassIfExists($validated['course_class_id'] ?? null);
        $this->assertNoConflict(
            (int) $validated['student_id'],
            $validated['course_class_id'] ?? null,
            ignoreId: (int) $discount->id,
        );

        $discount->update($this->normalize($validated));

        return $discount->fresh() ?? $discount;
    }

    public function destroy(StudentDiscount $discount): void
    {
        // 缴费单不引用 student_discounts（压倒规则在报价时试算留痕），
        // 直接删除即可；不想留痕的停用即可
        $discount->delete();
    }

    protected function assertStudentExists(int $studentId): void
    {
        if ($studentId <= 0 || ! Student::query()->whereKey($studentId)->exists()) {
            throw ValidationException::withMessages(['student_id' => '学员不存在']);
        }
    }

    protected function assertClassIfExists(mixed $courseClassId): void
    {
        if ($courseClassId === null || $courseClassId === '' || $courseClassId === 0) {
            return;
        }

        if (! CourseClass::query()->whereKey((int) $courseClassId)->exists()) {
            throw ValidationException::withMessages(['course_class_id' => '班级不存在']);
        }
    }

    /**
     * 同一学员同一班级（或同为全局）只允许一条生效中的个人优惠，
     * 否则 findActiveStudentDiscount 取「先建的那条」语义不明确。
     */
    protected function assertNoConflict(int $studentId, mixed $courseClassId, ?int $ignoreId = null): void
    {
        $classId = ($courseClassId !== null && $courseClassId !== '' && (int) $courseClassId > 0) ? (int) $courseClassId : null;

        $conflict = StudentDiscount::query()
            ->where('student_id', $studentId)
            ->where('is_active', true)
            ->where('discount_type', '!=', DiscountType::None->value)
            ->when($classId === null, fn ($q) => $q->whereNull('course_class_id'))
            ->when($classId !== null, fn ($q) => $q->where('course_class_id', $classId))
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($conflict) {
            $where = $classId === null ? '学员全局' : '该班级';

            throw ValidationException::withMessages([
                'student_id' => "该学员在{$where}已有一条生效中的个人优惠，请先停用或删除旧的一条",
            ]);
        }
    }

    /**
     * 校验后的载荷规整。
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function normalize(array $validated): array
    {
        $type = (string) $validated['discount_type'];
        $value = (float) $validated['discount_value'];

        if (! in_array($type, [DiscountType::None->value, DiscountType::Fixed->value, DiscountType::Percent->value], true)) {
            throw ValidationException::withMessages(['discount_type' => '优惠类型不合法']);
        }

        if ($type === DiscountType::Percent->value && ($value < 1 || $value > 99)) {
            throw ValidationException::withMessages(['discount_value' => '折扣须在 1-99 之间（85 = 八五折，收 85%）']);
        }

        if ($value < 0) {
            throw ValidationException::withMessages(['discount_value' => '优惠值不能为负']);
        }

        if ($type === DiscountType::None->value) {
            $value = 0.0;
        }

        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;

        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => '结束日期不能早于开始日期']);
        }

        $classId = ($validated['course_class_id'] ?? null);
        $classId = ($classId !== null && $classId !== '' && (int) $classId > 0) ? (int) $classId : null;

        return [
            'student_id' => (int) $validated['student_id'],
            'course_class_id' => $classId,
            'discount_type' => $type,
            'discount_value' => $value,
            'discount_note' => $validated['discount_note'] ?? null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }
}
