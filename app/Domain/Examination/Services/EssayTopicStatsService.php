<?php

namespace App\Domain\Examination\Services;

use App\Domain\Examination\Data\ExamType;
use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamEssayTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * 作文题频次统计（老仓 EssayTopicStatsService 移植：跨学年按学期 + 考试类型聚合，
 * 上学期 = 9—12 月与次年 1 月，下学期 = 2—8 月；按年级分块，题行按出现次数降序）。
 */
class EssayTopicStatsService
{
    /**
     * @return array<string, mixed>
     */
    public function getTopicFrequencyStats(Request $request): array
    {
        $examType = (string) $request->input('exam_type', ExamType::Midterm->value);
        if (ExamType::tryFrom($examType) === null) {
            $examType = ExamType::Midterm->value;
        }

        $term = (string) $request->input('term', 'first');
        if (! in_array($term, ['first', 'second'], true)) {
            $term = 'first';
        }

        /** @var Collection<int, ExamEssayTopic> $topics */
        $topics = ExamEssayTopic::query()
            ->with(['exam:id,name,exam_date,exam_type', 'school:id,name'])
            ->whereNotNull('grade')
            ->where('grade', '!=', '')
            ->whereHas('exam', function ($query) use ($examType, $term): void {
                $query->where('exam_type', $examType)
                    ->where(function ($termQuery) use ($term): void {
                        if ($term === 'first') {
                            // 上学期：9—12 月与次年 1 月（跨全部学年）
                            $termQuery->whereMonth('exam_date', '>=', 9)
                                ->orWhereMonth('exam_date', 1);
                        } else {
                            // 下学期：2—8 月
                            $termQuery->whereMonth('exam_date', '>=', 2)
                                ->whereMonth('exam_date', '<=', 8);
                        }
                    });
            })
            ->get();

        /** @var list<array{grade: string, totals: array<string, int>, rows: list<array<string, mixed>>}> $byGrade */
        $byGrade = $topics
            ->groupBy(fn (ExamEssayTopic $topic): string => (string) $topic->grade)
            ->map(fn (Collection $gradeTopics, string $grade): array => [
                'grade' => $grade,
                ...$this->buildGradeStats($gradeTopics),
            ])
            ->sortBy(fn (array $row): int => ExamService::gradeOrder($row['grade']))
            ->pipe(fn ($rows): array => array_values($rows->all()));

        $allRows = collect($byGrade)->flatMap(fn (array $grade): array => $grade['rows']);

        return [
            'filters' => [
                'exam_type' => $examType,
                'term' => $term,
            ],
            'term_label' => $term === 'first' ? '上学期' : '下学期',
            'term_months' => $term === 'first' ? '每年 9 月—次年 1 月' : '每年 2 月—8 月',
            'totals' => [
                'topic_rows' => $topics->count(),
                'distinct_topics' => $allRows->pluck('topic')->unique()->count(),
                'exams' => $topics->pluck('exam_id')->unique()->count(),
                'grades' => count($byGrade),
            ],
            'by_grade' => $byGrade,
            'examTypeOptions' => ExamType::options(),
            'termOptions' => [
                'first' => '上学期',
                'second' => '下学期',
            ],
        ];
    }

    /**
     * @param  Collection<int, ExamEssayTopic>  $topics
     * @return array{totals: array{topic_rows: int, distinct_topics: int, exams: int}, rows: list<array<string, mixed>>}
     */
    protected function buildGradeStats(Collection $topics): array
    {
        $totalRows = $topics->count();

        /** @var list<array{topic: string, occurrence_count: int, exam_count: int, school_count: int, percent: float, exams: list<array<string, mixed>>}> $rows */
        $rows = $topics
            ->groupBy(fn (ExamEssayTopic $topic): string => trim((string) $topic->topic))
            ->filter(fn ($_, string $topicText): bool => $topicText !== '')
            ->map(function (Collection $group, string $topicText) use ($totalRows): array {
                $exams = $group
                    ->pluck('exam')
                    ->filter()
                    ->unique('id')
                    ->sortByDesc(fn (Exam $exam): string => $exam->exam_date->format('Y-m-d'))
                    ->values()
                    ->map(fn (Exam $exam): array => [
                        'id' => $exam->id,
                        'name' => $exam->name,
                        'display_name' => $exam->display_name,
                        'exam_date' => $exam->exam_date->format('Y-m-d'),
                    ])
                    ->pipe(fn ($examRows): array => array_values($examRows->all()));

                $occurrenceCount = $group->count();

                return [
                    'topic' => $topicText,
                    'occurrence_count' => $occurrenceCount,
                    'exam_count' => count($exams),
                    'school_count' => $group->pluck('school_id')->unique()->count(),
                    'percent' => $totalRows > 0
                        ? round(($occurrenceCount / $totalRows) * 100, 1)
                        : 0.0,
                    'exams' => $exams,
                ];
            })
            ->sortBy([
                ['occurrence_count', 'desc'],
                ['exam_count', 'desc'],
                ['topic', 'asc'],
            ])
            ->pipe(fn ($gradeRows): array => array_values($gradeRows->all()));

        return [
            'totals' => [
                'topic_rows' => $totalRows,
                'distinct_topics' => count($rows),
                'exams' => $topics->pluck('exam_id')->unique()->count(),
            ],
            'rows' => $rows,
        ];
    }
}
