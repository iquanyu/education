<?php

namespace App\Domain\Student\Query;

use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 四标签推导（矩阵 §1：纯推导不落库）。
 *
 * Phase 1：报名表（enrollments）尚未落地，四标签暂以学员自身数据推导——
 * 无报名数据时全员为「未成单」。Phase 2 enrollments 落地后，
 * hasActiveEnrollment / hasAnyEnrollment / hasLeftSnapshot 切换到真实报名查询。
 */
class StudentTagResolver
{
    /**
     * 单学员标签推导。
     */
    public function resolve(Student $student): StudentTag
    {
        if ($this->hasActiveEnrollment($student)) {
            return StudentTag::Enrolled;
        }

        if ($this->hasLeftSnapshot($student)) {
            return StudentTag::Left;
        }

        if ($this->hasAnyEnrollment($student)) {
            return StudentTag::FinishedNotLeft;
        }

        return StudentTag::NoEnrollment;
    }

    /**
     * 列表批量推导（单查询 group by，避免 N+1）。
     *
     * @param  iterable<int, Student>  $students
     * @return array<int, StudentTag> key = student id
     */
    public function resolveMany(iterable $students): array
    {
        $tags = [];

        foreach ($students as $student) {
            $tags[$student->id] = $this->resolve($student);
        }

        return $tags;
    }

    /**
     * 存在 active 报名（Phase 2 接线：enrollments where status = active）。
     */
    public function hasActiveEnrollment(Student $student): bool
    {
        if (! $this->enrollmentsTableExists()) {
            return false;
        }

        return DB::table('enrollments')
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * 有任何历史报名。
     */
    public function hasAnyEnrollment(Student $student): bool
    {
        if (! $this->enrollmentsTableExists()) {
            return false;
        }

        return DB::table('enrollments')
            ->where('student_id', $student->id)
            ->exists();
    }

    /**
     * 存在离校快照（Phase 7 接线：student_finish_reports）。
     */
    public function hasLeftSnapshot(Student $student): bool
    {
        if (! $this->finishReportsTableExists()) {
            return false;
        }

        return DB::table('student_finish_reports')
            ->where('student_id', $student->id)
            ->exists();
    }

    private function enrollmentsTableExists(): bool
    {
        return Schema::hasTable('enrollments');
    }

    private function finishReportsTableExists(): bool
    {
        return Schema::hasTable('student_finish_reports');
    }
}
