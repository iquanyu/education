<?php

namespace App\Domain\Examination\Services;

use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use Carbon\CarbonInterface;

/**
 * 学年学期服务（老仓 AcademicTermService 移植：9 月起学年，每学期一场期中一场期末默认考）。
 */
class AcademicTermService
{
    /**
     * 确保本学年每学期有一场期中 + 一场期末（月考/其他考试保持手工创建）。
     *
     * @return int 新建场数
     */
    public function ensureDefaultTermExams(?int $academicYear = null): int
    {
        $academicYear ??= $this->currentAcademicYear();
        $created = 0;

        $defaults = [
            [
                'term' => 'first',
                'type' => ExamType::Midterm,
                'name' => sprintf('%d-%d学年上学期期中', $academicYear, $academicYear + 1),
                'exam_date' => sprintf('%d-11-15', $academicYear),
            ],
            [
                'term' => 'first',
                'type' => ExamType::Final,
                'name' => sprintf('%d-%d学年上学期期末', $academicYear, $academicYear + 1),
                'exam_date' => sprintf('%d-01-15', $academicYear + 1),
            ],
            [
                'term' => 'second',
                'type' => ExamType::Midterm,
                'name' => sprintf('%d-%d学年下学期期中', $academicYear, $academicYear + 1),
                'exam_date' => sprintf('%d-04-15', $academicYear + 1),
            ],
            [
                'term' => 'second',
                'type' => ExamType::Final,
                'name' => sprintf('%d-%d学年下学期期末', $academicYear, $academicYear + 1),
                'exam_date' => sprintf('%d-06-30', $academicYear + 1),
            ],
        ];

        foreach ($defaults as $default) {
            [$from, $to] = $this->academicTermDateRange($academicYear, $default['term']);

            $existsInTerm = Exam::query()
                ->where('exam_type', $default['type'])
                ->whereDate('exam_date', '>=', $from)
                ->whereDate('exam_date', '<=', $to)
                ->exists();

            if ($existsInTerm) {
                continue;
            }

            $exam = Exam::query()->firstOrCreate(
                [
                    'exam_type' => $default['type'],
                    'exam_date' => $default['exam_date'],
                ],
                [
                    'name' => $default['name'],
                ],
            );

            if ($exam->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * 学年按 9 月起点标记（如 2025 => 2025-2026 学年）。
     */
    public function currentAcademicYear(?CarbonInterface $date = null): int
    {
        $date ??= now();

        return $date->month >= 9 ? $date->year : $date->year - 1;
    }

    /**
     * @return array{0: string, 1: string} Y-m-d 起止
     */
    public function academicTermDateRange(int $academicYear, string $term): array
    {
        if ($term === 'second') {
            return [
                sprintf('%d-02-01', $academicYear + 1),
                sprintf('%d-08-31', $academicYear + 1),
            ];
        }

        return [
            sprintf('%d-09-01', $academicYear),
            sprintf('%d-01-31', $academicYear + 1),
        ];
    }
}
