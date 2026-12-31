<?php

namespace App\Domain\Student\Query;

use App\Domain\Access\Data\Sensitive;
use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;

/**
 * 学员详情 DTO（#[Sensitive] PII：手机号打码 / 其余敏感项置 null）。
 * 与列表行 DTO 同口径，Controller show() 出参统一过 DtoRedactor。
 */
class StudentDetailDto
{
    public function __construct(
        public int $id,
        public string $name,
        public string $gender,
        public ?string $birth_date,
        public ?int $age,
        public ?string $school_name,
        public ?string $grade,
        public ?string $class_name,
        public ?string $community_name,
        #[Sensitive]
        public ?string $address,
        public ?string $parent_name,
        #[Sensitive]
        public ?string $parent_phone,
        public string $parent_relation,
        public string $source,
        #[Sensitive]
        public ?string $remark,
        public string $tag,
    ) {}

    public static function from(Student $student, StudentTag $tag): self
    {
        return new self(
            id: $student->id,
            name: $student->name,
            gender: $student->gender->label(),
            birth_date: $student->birth_date?->format('Y-m-d'),
            age: $student->age,
            school_name: $student->school?->name,
            grade: $student->grade,
            class_name: $student->class_name,
            community_name: $student->community?->name,
            address: $student->address,
            parent_name: $student->parent_name,
            parent_phone: $student->parent_phone,
            parent_relation: $student->parent_relation->label(),
            source: $student->source->label(),
            remark: $student->remark,
            tag: $tag->label(),
        );
    }
}
