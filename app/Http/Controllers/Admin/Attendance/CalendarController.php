<?php

namespace App\Http\Controllers\Admin\Attendance;

use App\Domain\Attendance\Query\CalendarQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 教学日历（月历视图 + 当日班级）。
 */
class CalendarController extends Controller
{
    public function __construct(
        protected CalendarQuery $query,
    ) {}

    public function index(Request $request): Response
    {
        $month = $this->normalizeMonth((string) $request->query('month', ''));

        return Inertia::render('attendance/Index', [
            'calendar' => $this->query->month($month, $request->user()),
            'month' => $month,
            'today' => today()->toDateString(),
        ]);
    }

    public function day(Request $request): JsonResponse
    {
        $date = (string) $request->query('date', today()->toDateString());

        $validated = validator(['date' => $date], ['date' => ['required', 'date']])->validate();

        return response()->json([
            'date' => $validated['date'],
            'classes' => $this->query->day($validated['date'], $request->user()),
        ]);
    }

    protected function normalizeMonth(string $month): string
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return $month;
        }

        return today()->format('Y-m');
    }
}
