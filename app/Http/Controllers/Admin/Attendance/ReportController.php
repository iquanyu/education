<?php

namespace App\Http\Controllers\Admin\Attendance;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Attendance\Query\GapQuery;
use App\Domain\Attendance\Query\StatisticsQuery;
use App\Domain\Attendance\Services\AttendanceExportService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 漏点名 + 统计 + 导出。
 */
class ReportController extends Controller
{
    public function __construct(
        protected GapQuery $gaps,
        protected StatisticsQuery $statistics,
        protected AttendanceExportService $exporter,
        protected DtoRedactor $redactor,
    ) {}

    public function gaps(Request $request): InertiaResponse
    {
        $from = (string) $request->query('from', today()->startOfMonth()->toDateString());
        $to = (string) $request->query('to', today()->toDateString());
        $tab = (string) $request->query('tab', 'unmarked');

        $report = $this->gaps->report($from, $to, $request->user());

        return Inertia::render('attendance/Gaps', [
            'unmarked' => $this->redactor->redactAll($report['unmarked'], $request->user())->values()->all(),
            'leaves' => $this->redactor->redactAll($report['leaves'], $request->user())->values()->all(),
            'summary' => $report['summary'],
            'filters' => ['from' => $from, 'to' => $to, 'tab' => $tab],
        ]);
    }

    public function exportGaps(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'tab' => ['nullable', 'in:unmarked,leave'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date'],
        ]);

        $tab = $validated['tab'] ?? 'unmarked';

        return response()->streamDownload(
            function () use ($tab, $validated, $request) {
                echo $this->exporter->exportGaps($tab, $validated['from'], $validated['to'], $request->user());
            },
            '漏点名报告_'.$tab.'_'.$validated['from'].'_'.$validated['to'].'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function statistics(Request $request): InertiaResponse
    {
        $filters = [
            'class_id' => (int) $request->query('class_id', '0'),
            'date_from' => $this->nullableDate($request, 'date_from'),
            'date_to' => $this->nullableDate($request, 'date_to'),
        ];

        $data = $filters['class_id'] > 0
            ? $this->statistics->forClass($filters)
            : null;

        return Inertia::render('attendance/Statistics', [
            'data' => $data,
            'filters' => [
                'class_id' => $filters['class_id'],
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
            ],
            'classes' => $this->classOptions($request),
        ]);
    }

    public function exportStatistics(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $filters = [
            'class_id' => (int) $validated['class_id'],
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
        ];

        $class = CourseClass::query()->findOrFail($filters['class_id']);
        $this->authorize('view', $class);

        $suffix = ($filters['date_from'] ?? 'all').'~'.($filters['date_to'] ?? 'now');

        return response()->streamDownload(
            function () use ($filters) {
                echo $this->exporter->exportStatistics($filters);
            },
            '考勤统计_'.$class->name.'_'.$suffix.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    protected function nullableDate(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * 班级下拉（teacher 限本班）。
     *
     * @return array<int, array{value: int, label: string, courseName: string}>
     */
    protected function classOptions(Request $request): array
    {
        $query = CourseClass::query()->with('course:id,name')->orderBy('name');

        if (! $request->user()->canManageOperations()) {
            $teacherId = $request->user()->teacher?->id;

            if ($teacherId === null) {
                return [];
            }

            $query->where('teacher_id', $teacherId);
        }

        return $query->get()
            ->map(fn (CourseClass $class) => [
                'value' => $class->id,
                'label' => $class->name,
                'courseName' => $class->course->name,
            ])
            ->values()
            ->all();
    }
}
