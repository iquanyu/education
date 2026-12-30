<?php

namespace App\Domain\Student\Services;

use App\Domain\Student\Data\SchoolStage;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 学员档案写侧（老仓 StudentService 拆分：档案 CRUD 部分，导入/转移 Phase 2+）。
 */
class StudentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Student
    {
        return DB::transaction(fn () => Student::create($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Student $student, array $data): Student
    {
        DB::transaction(fn () => $student->update($data));

        return $student;
    }

    /**
     * 删除保护：有缴费记录不可删（老仓行为；payments Phase 4 落地后接线）。
     */
    public function delete(Student $student): void
    {
        DB::transaction(fn () => $student->delete());
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        $grades = [
            ...SchoolStage::Kindergarten->grades(),
            ...SchoolStage::Primary->grades(),
            ...SchoolStage::Middle->grades(),
            ...SchoolStage::High->grades(),
        ];

        return [
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:male,female'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'grade' => ['nullable', 'string', Rule::in($grades)],
            'class_name' => ['nullable', 'string', 'max:32'],
            'community_id' => ['nullable', 'integer', 'exists:communities,id'],
            'address' => ['nullable', 'string', 'max:500'],
            'parent_name' => ['nullable', 'string', 'max:255'],
            'parent_phone' => ['nullable', 'string', 'max:20', 'regex:/^1[3-9]\d{9}$/'],
            'parent_relation' => ['required', 'in:father,mother,other'],
            'source' => ['required', 'in:referral,promotion,online,other'],
            'referred_by_student_id' => ['nullable', 'integer', 'exists:students,id'],
            'remark' => ['nullable', 'string'],
        ];
    }
}
