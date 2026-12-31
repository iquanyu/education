<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 课程写侧。
 *
 * 老仓行为差异：老仓课程 status 三态（active/inactive/finished），
 * 新仓按矩阵 #16 拆分——status 只剩生命周期（active/finished），
 * 「停止招生」是 is_enrollable 布尔（表单可写、无副作用、随时切换）。
 */
class CourseService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Course
    {
        return DB::transaction(function () use ($data): Course {
            return Course::create($this->normalize($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Course $course, array $data): Course
    {
        DB::transaction(function () use ($course, $data): void {
            $course->update($this->normalize($data));
        });

        return $course;
    }

    /**
     * 删除保护：已结课或有班级的课程拒删（老仓行为收严——班级是排课历史载体）。
     */
    public function delete(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            if ($course->status === CourseStatus::Finished) {
                throw ValidationException::withMessages([
                    'course' => '课程已结课，只能查看历史报告，不能删除',
                ]);
            }

            if ($course->classes()->exists()) {
                throw ValidationException::withMessages([
                    'course' => '课程下已有班级，不能删除；如不再招生可停止招生',
                ]);
            }

            $course->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        // 生命周期状态不可经表单写入（finished 只能由结课流程写入，矩阵 §2）
        unset($data['status']);

        // 绑定年级时 grade 必填；通用课程忽略 grade
        if (($data['grade_type'] ?? null) === 'general') {
            $data['grade'] = null;
        }

        return $data;
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'course_type' => ['required', Rule::in(['spring_autumn', 'winter_summer'])],
            'grade_type' => ['required', Rule::in(['specific', 'general'])],
            'grade' => ['required_if:grade_type,specific', 'nullable', 'string', 'max:32'],
            'total_lessons' => ['required', 'integer', 'min:1', 'max:500'],
            'lesson_duration' => ['required', 'integer', 'min:30', 'max:240'],
            'lesson_price' => ['required', 'numeric', 'min:0', 'max:99999'],
            'total_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'is_enrollable' => ['required', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * 验证字段中文名——课程表单的 name 是课程名称，不能落回全局「姓名」翻译。
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => '课程名称',
            'description' => '课程简介',
            'course_type' => '课程类型',
            'grade_type' => '年级类型',
            'grade' => '年级',
            'total_lessons' => '总课次',
            'lesson_duration' => '单次时长',
            'lesson_price' => '单次课价',
            'total_price' => '课程总价',
            'is_enrollable' => '允许报名',
            'start_date' => '开始日期',
            'end_date' => '结束日期',
            'remark' => '备注',
        ];
    }
}
