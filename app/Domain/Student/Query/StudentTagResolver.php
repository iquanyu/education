<?php

namespace App\Domain\Student\Query;

use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 四标签推导（矩阵 §1：纯推导不落库）。
 *
 * enrollments 已接线（Phase 2）：active 报名 → 在读；离校快照 → 离校；
 * 仅历史报名（无 active）→ 已结课未离校；无报名 → 未成单。
 * student_finish_reports 离校快照 Phase 7 落地，当前探测降级为 false。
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
     * 列表批量推导（三条分组查询，避免逐学员 N+1）。
     *
     * 优先级与 resolve() 一致：在读 > 离校 > 有历史 > 未成单。
     *
     * @param  iterable<int, Student>  $students
     * @return array<int, StudentTag> key = student id
     */
    public function resolveMany(iterable $students): array
    {
        $ids = [];
        foreach ($students as $student) {
            $ids[] = $student->id;
        }

        if ($ids === []) {
            return [];
        }

        $tags = [];

        $enrolledIds = $this->enrollmentsTableExists()
            ? DB::table('enrollments')
                ->whereIn('student_id', $ids)
                ->where('status', 'active')
                ->pluck('student_id')
                ->all()
            : [];

        $leftIds = $this->finishReportsTableExists()
            ? DB::table('student_finish_reports')
                ->whereIn('student_id', $ids)
                ->pluck('student_id')
                ->all()
            : [];

        $anyIds = $this->enrollmentsTableExists()
            ? DB::table('enrollments')
                ->whereIn('student_id', $ids)
                ->pluck('student_id')
                ->all()
            : [];

        $enrolled = array_flip($enrolledIds);
        $left = array_flip($leftIds);
        $any = array_flip($anyIds);

        foreach ($ids as $id) {
            $tags[$id] = match (true) {
                isset($enrolled[$id]) => StudentTag::Enrolled,
                isset($left[$id]) => StudentTag::Left,
                isset($any[$id]) => StudentTag::FinishedNotLeft,
                default => StudentTag::NoEnrollment,
            };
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
