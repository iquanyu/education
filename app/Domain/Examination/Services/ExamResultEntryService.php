<?php

namespace App\Domain\Examination\Services;

use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamResult;
use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 成绩录入服务（老仓 ExamResultEntryService 移植：每考每生一条 updateOrCreate、
 * trend 基线 = exam_date 倒序最近一条非本场成绩、部分录入只写已填学员）。
 */
class ExamResultEntryService
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function storeResults(Exam $exam, array $validated): void
    {
        DB::transaction(function () use ($exam, $validated): void {
            $studentIds = [];

            foreach ($validated['results'] as $row) {
                $studentId = (int) $row['student_id'];

                if (! in_array($studentId, $studentIds, true)) {
                    $studentIds[] = $studentId;
                }
            }

            $baselinesByStudent = $this->latestResultsByStudent($studentIds, $exam->id);

            foreach ($validated['results'] as $result) {
                $lastResult = $baselinesByStudent->get($result['student_id']);

                $percentage = (float) $result['total_score'] > 0
                    ? round(((float) $result['score'] / (float) $result['total_score']) * 100, 2)
                    : 0.0;

                $trend = 'stable';

                if ($lastResult !== null) {
                    $lastPercentage = (float) $lastResult->total_score > 0
                        ? ((float) $lastResult->score / (float) $lastResult->total_score) * 100
                        : 0.0;
                    $trend = $percentage > $lastPercentage ? 'up' :
                        ($percentage < $lastPercentage ? 'down' : 'stable');
                }

                ExamResult::updateOrCreate(
                    [
                        'exam_id' => $exam->id,
                        'student_id' => $result['student_id'],
                    ],
                    [
                        'course_class_id' => $validated['course_class_id'] ?? null,
                        'score' => $result['score'],
                        'total_score' => $result['total_score'],
                        'remark' => $result['remark'] ?? null,
                        'trend' => $trend,
                    ],
                );
            }

            OperationLogService::log(
                OperationLog::MODULE_EXAM,
                OperationLog::ACTION_RECORD_RESULT,
                "录入考试【{$exam->name}】成绩",
                $exam->getMorphClass(),
                $exam->id,
                null,
                ['results_count' => count($validated['results'])],
            );
        });
    }

    /**
     * 预取每名学员最近一条早前成绩（按 exam_date 倒序，再按 id 倒序）。
     *
     * @param  list<int>  $studentIds
     * @return Collection<int, ExamResult>
     */
    protected function latestResultsByStudent(array $studentIds, int $excludeExamId): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        /** @var Collection<int, ExamResult> $results */
        $results = ExamResult::query()
            ->whereIn('exam_results.student_id', $studentIds)
            ->where('exam_results.exam_id', '!=', $excludeExamId)
            ->join('exams', 'exams.id', '=', 'exam_results.exam_id')
            ->orderByDesc('exams.exam_date')
            ->orderByDesc('exam_results.id')
            ->select('exam_results.*')
            ->get()
            ->unique('student_id')
            ->keyBy(fn (ExamResult $result): int => (int) $result->student_id);

        return $results;
    }
}
