<?php

namespace App\Domain\Operations\Services;

use App\Domain\Enrollment\Data\PaymentStatus;
use App\Domain\Directory\Models\School;
use App\Domain\Enrollment\Models\Enrollment;
use App\Domain\Student\Data\SchoolStage;
use App\Domain\Student\Data\StudentSource;
use App\Domain\Student\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 学员洞察（老仓 StudentInsightsService 移植）。
 *
 * 三个视图：学校×年级矩阵 / 来源渠道 / 学员关系图（同学/小区/转介绍）。
 * 新仓无 students.status：矩阵按在读推导（active 报名）口径。
 */
class StudentInsightsService
{
    public function __construct(public User $user) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $tab = (string) $request->query('tab', 'matrix');
        if (! in_array($tab, ['matrix', 'graph', 'channels'], true)) {
            $tab = 'matrix';
        }

        $schoolId = $request->filled('school_id') ? (int) $request->query('school_id') : null;
        $egoStudentId = $request->filled('student_id') ? (int) $request->query('student_id') : null;

        return [
            'tab' => $tab,
            'filters' => [
                'school_id' => $schoolId,
                'student_id' => $egoStudentId,
            ],
            'schools' => School::query()->orderBy('name')->get(['id', 'name']),
            'trialFunnel' => $this->trialFunnel(),
            'matrix' => $tab === 'matrix' ? $this->schoolGradeMatrix($schoolId) : null,
            'channels' => $tab === 'channels' ? $this->channelStats() : null,
            'ego' => $tab === 'graph' && $egoStudentId ? $this->egoGraph($egoStudentId) : null,
        ];
    }

    /**
     * 试听转化漏斗：试听 N 人 → 确认 M 人（含已缴费）。
     *
     * @return array{month_trials: int, month_confirmed: int, conversion_rate: float|null}
     */
    protected function trialFunnel(): array
    {
        $enrollments = Enrollment::query()
            ->whereIn('payment_status', [PaymentStatus::Trial->value, PaymentStatus::PendingPayment->value, PaymentStatus::Paid->value])
            ->whereNotNull('trial_at')
            ->get(['student_id', 'trial_at', 'confirmed_at']);

        $inWindow = fn ($date): bool => Carbon::parse($date)->gte(now()->subDays(30));

        $recent = $enrollments->filter(fn ($e) => $inWindow($e->trial_at));
        $confirmed = $recent->filter(fn ($e) => $e->confirmed_at !== null);

        return [
            'month_trials' => $recent->count(),
            'month_confirmed' => $confirmed->count(),
            'conversion_rate' => $recent->count() > 0
                ? round($confirmed->count() / $recent->count() * 100, 1)
                : null,
        ];
    }

    /**
     * 「在读」学员 ID 列表（active 报名）。
     *
     * @return list<int>
     */
    protected function activeStudentIds(): array
    {
        return array_values(
            Enrollment::query()
                ->where('status', 'active')
                ->distinct()
                ->pluck('student_id')
                ->map(fn ($id) => (int) $id)
                ->all(),
        );
    }

    /**
     * 学校 × 年级矩阵（在读学员）。
     *
     * @return array<string, mixed>
     */
    public function schoolGradeMatrix(?int $schoolId = null): array
    {
        $query = Student::query()
            ->select(['id', 'name', 'school_id', 'grade'])
            ->whereIntegerInRaw(
                'id',
                $this->activeStudentIds() ?: [0],
            )
            ->orderBy('name');

        if ($schoolId !== null) {
            $query->where('school_id', $schoolId);
        }

        $students = $query->get();
        $schoolNames = School::query()
            ->whereIn('id', $students->pluck('school_id')->filter()->unique())
            ->pluck('name', 'id');

        $gradeOrder = [
            ...SchoolStage::Kindergarten->grades(),
            ...SchoolStage::Primary->grades(),
            ...SchoolStage::Middle->grades(),
            ...SchoolStage::High->grades(),
        ];

        $schoolTotals = [];
        $gradeMap = [];

        foreach ($students as $student) {
            $sid = (int) ($student->school_id ?? 0);
            $grade = (string) ($student->grade ?: '未填年级');
            $sidKey = (string) $sid;

            $schoolTotals[$sid] = ($schoolTotals[$sid] ?? 0) + 1;
            $gradeMap[$grade] ??= ['grade' => $grade, 'total' => 0, 'cells' => []];
            $gradeMap[$grade]['total']++;
            $gradeMap[$grade]['cells'][$sidKey] ??= [];
            $gradeMap[$grade]['cells'][$sidKey][] = [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
            ];
        }

        $schoolColumns = collect($schoolTotals)
            ->map(fn (int $total, int|string $sid) => [
                'id' => (int) $sid,
                'name' => ((int) $sid) > 0
                    ? (string) ($schoolNames[(int) $sid] ?? '未知学校')
                    : '未填学校',
                'total' => $total,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();

        $rows = collect($gradeMap)
            ->sortBy(function (array $item) use ($gradeOrder) {
                $index = array_search($item['grade'], $gradeOrder, true);

                return $index === false ? 999 : $index;
            })
            ->values()
            ->map(fn (array $item) => [
                'grade' => $item['grade'],
                'total' => $item['total'],
                'cells' => $item['cells'],
            ])
            ->all();

        return [
            'summary' => [
                'total' => $students->count(),
                'schools' => count($schoolColumns),
                'grades' => count($rows),
            ],
            'school_columns' => $schoolColumns,
            'rows' => $rows,
        ];
    }

    /**
     * 来源渠道。
     *
     * @return array<string, mixed>
     */
    public function channelStats(): array
    {
        $sourceLabels = [];
        foreach (StudentSource::cases() as $case) {
            $sourceLabels[$case->value] = $case->label();
        }

        $sources = DB::table('students')
            ->selectRaw('source, COUNT(*) as count')
            ->groupBy('source')
            ->get()
            ->map(fn (\stdClass $item) => [
                'name' => $sourceLabels[$item->source] ?? '未知',
                'count' => (int) $item->count,
            ])
            ->values()
            ->all();

        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();
        $monthNew = Student::query()->whereBetween('created_at', [$monthStart, $monthEnd]);
        $monthNewTotal = (clone $monthNew)->count();
        $monthNewReferral = (clone $monthNew)
            ->where('source', StudentSource::Referral->value)
            ->count();

        return [
            'sources' => $sources,
            'top_referrers' => $this->topReferrers(20, withReferrals: true),
            'month_new_total' => $monthNewTotal,
            'month_new_referral' => $monthNewReferral,
            'month_referral_share' => $monthNewTotal > 0
                ? round($monthNewReferral / $monthNewTotal, 4)
                : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topReferrers(int $limit = 10, bool $withReferrals = false): array
    {
        $counts = DB::table('students')
            ->whereNotNull('referred_by_student_id')
            ->selectRaw('referred_by_student_id, COUNT(*) as count')
            ->groupBy('referred_by_student_id')
            ->orderByDesc('count')
            ->limit($limit)
            ->get();

        if ($counts->isEmpty()) {
            return [];
        }

        $ids = $counts->pluck('referred_by_student_id');
        $names = Student::query()->whereIn('id', $ids)->pluck('name', 'id');

        $referralsByReferrer = $withReferrals
            ? Student::query()
                ->whereIn('referred_by_student_id', $ids)
                ->orderBy('name')
                ->get(['id', 'name', 'referred_by_student_id'])
                ->groupBy('referred_by_student_id')
            : collect();

        $mapped = $counts->map(function ($row) use ($names, $referralsByReferrer, $withReferrals) {
            $item = [
                'id' => (int) $row->referred_by_student_id,
                'name' => (string) ($names[$row->referred_by_student_id] ?? '已删除学员'),
                'count' => (int) $row->count,
            ];

            if ($withReferrals) {
                $item['referrals'] = ($referralsByReferrer->get($row->referred_by_student_id) ?? collect())
                    ->map(fn ($student) => ['id' => (int) $student->id, 'name' => (string) $student->name])
                    ->values()
                    ->all();
            }

            return $item;
        })
            ->sortBy([
                ['count', 'desc'],
                ['name', 'asc'],
            ])
            ->values();

        return array_values($mapped->all());
    }

    /**
     * 学员关系图（中心 + 同班同学/小区邻居/转介绍双向）。
     *
     * @return array<string, mixed>|null
     */
    public function egoGraph(int $studentId): ?array
    {
        $center = Student::query()
            ->with(['school:id,name', 'community:id,name'])
            ->whereKey($studentId)
            ->first();

        if ($center === null) {
            return null;
        }

        $mapMember = fn (Student $student): array => [
            'id' => (int) $student->id,
            'name' => (string) $student->name,
            'grade' => $student->grade,
        ];

        $visibleBase = Student::query()
            ->whereKeyNot($center->id);

        $classmates = collect();
        $classmateIds = [];
        if ($center->school_id && $center->grade && $center->class_name) {
            $classmates = (clone $visibleBase)
                ->where('school_id', $center->school_id)
                ->where('grade', $center->grade)
                ->where('class_name', $center->class_name)
                ->orderBy('name')
                ->get(['id', 'name', 'grade']);
            $classmateIds = $classmates->pluck('id')->all();
        }

        $communityNeighbors = collect();
        if ($center->community_id) {
            $communityNeighbors = (clone $visibleBase)
                ->where('community_id', $center->community_id)
                ->when($classmateIds !== [], fn ($q) => $q->whereNotIn('id', $classmateIds))
                ->orderBy('name')
                ->get(['id', 'name', 'grade']);
        }

        $referrers = collect();
        if ($center->referred_by_student_id) {
            $referrer = Student::query()
                ->whereKey((int) $center->referred_by_student_id)
                ->first(['id', 'name', 'grade']);
            if ($referrer !== null) {
                $referrers = collect([$referrer]);
            }
        }

        $referrals = (clone $visibleBase)
            ->where('referred_by_student_id', $center->id)
            ->where('source', StudentSource::Referral->value)
            ->orderBy('name')
            ->get(['id', 'name', 'grade']);

        return [
            'center' => [
                'id' => (int) $center->id,
                'name' => $center->name,
                'school' => $center->school?->name,
                'grade' => $center->grade,
                'class_name' => $center->class_name,
                'community' => $center->community?->name,
            ],
            'summary' => [
                'classmate' => $classmates->count(),
                'community' => $communityNeighbors->count(),
                'referrer' => $referrers->count(),
                'referral' => $referrals->count(),
            ],
            'groups' => [
                'referrer' => $referrers->map($mapMember)->values()->all(),
                'referral' => $referrals->map($mapMember)->values()->all(),
                'classmate' => $classmates->map($mapMember)->values()->all(),
                'community' => $communityNeighbors->map($mapMember)->values()->all(),
            ],
        ];
    }
}
