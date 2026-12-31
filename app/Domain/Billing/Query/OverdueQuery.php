<?php

namespace App\Domain\Billing\Query;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\InstallmentStatus;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentInstallment;
use App\Domain\Billing\Models\StudentCreditLedger;
use App\Domain\Billing\Services\Installments\InstallmentService;
use App\Domain\Billing\Services\QuotingService;
use App\Domain\Operations\Services\PaymentReminderService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 欠费名单读侧（老仓 OverduePaymentService 移植，三口径金额）。
 *
 * 三口径：unpaid_amount = max(锚点应收, 月缴逾期)；settlement = |负余额|×单价；
 * installment_overdue_amount = 月缴逾期合计。催费提醒计数随 Phase 6 通信域接线。
 */
class OverdueQuery
{
    public function __construct(
        protected InstallmentService $installments,
    ) {}

    /**
     * 欠费名单：报名 overdue / 本课余额为负 / 存在逾期月缴，三条件并集。
     *
     * @param  array{keyword?: string|null, class_ids?: list<int>|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function overdueStudents(array $filters = []): array
    {
        $results = DB::table('enrollments')
            ->join('students', 'enrollments.student_id', '=', 'students.id')
            ->join('course_classes', 'enrollments.course_class_id', '=', 'course_classes.id')
            ->join('courses', 'course_classes.course_id', '=', 'courses.id')
            ->leftJoin('student_course_credits', function ($join): void {
                $join->on('student_course_credits.student_id', '=', 'enrollments.student_id')
                    ->on('student_course_credits.course_id', '=', 'courses.id');
            })
            ->leftJoin('payments', function ($join): void {
                $join->on('payments.student_id', '=', 'enrollments.student_id')
                    ->on('payments.course_class_id', '=', 'enrollments.course_class_id')
                    ->where('payments.status', '=', 'paid');
            })
            ->select(
                'students.id as student_id',
                'students.name as student_name',
                'students.parent_name as parent_name',
                'students.parent_phone as parent_phone',
                'enrollments.course_class_id as class_id',
                'course_classes.name as class_name',
                'courses.id as course_id',
                'courses.name as course_name',
                'courses.lesson_price',
                'courses.total_lessons',
                'enrollments.enrolled_at',
                'enrollments.due_date',
                'enrollments.payment_status',
                DB::raw('COALESCE(student_course_credits.lesson_credit, 0) as lesson_credit'),
                DB::raw('COALESCE(SUM(payments.final_amount), 0) as paid_amount'),
            )
            // 含 finished 报名：课程结课不代收欠课（先清账再结课），欠款随人走
            // 留在负余额/逾期分期上继续催缴——老仓学员结课决策同口径
            ->whereIn('enrollments.status', ['active', 'finished'])
            ->where(function ($q): void {
                $q->where('enrollments.payment_status', 'overdue')
                    ->orWhereRaw('COALESCE(student_course_credits.lesson_credit, 0) < 0')
                    ->orWhereExists(function ($sub): void {
                        $sub->selectRaw('1')
                            ->from('payment_installments')
                            ->whereColumn('payment_installments.student_id', 'enrollments.student_id')
                            ->whereColumn('payment_installments.course_class_id', 'enrollments.course_class_id')
                            ->where('payment_installments.status', InstallmentStatus::Overdue->value)
                            ->whereNull('payment_installments.cancelled_at');
                    });
            })
            ->groupBy(
                'students.id',
                'students.name',
                'students.parent_name',
                'students.parent_phone',
                'enrollments.course_class_id',
                'course_classes.name',
                'courses.id',
                'courses.name',
                'courses.lesson_price',
                'courses.total_lessons',
                'enrollments.enrolled_at',
                'enrollments.due_date',
                'enrollments.payment_status',
                'student_course_credits.lesson_credit',
            );

        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $results->where('students.name', 'like', "%{$keyword}%");
        }

        if (! empty($filters['class_ids'])) {
            $results->whereIn('course_classes.id', $filters['class_ids']);
        }

        $results = $results
            ->orderByRaw('COALESCE(student_course_credits.lesson_credit, 0) asc')
            ->get()
            ->map(function (object $row): object {
                // 逾期天数：缴费截止日（空则回退报名日）距今，未过期为 0
                $anchor = $row->due_date ?? substr((string) $row->enrolled_at, 0, 10);
                $row->overdue_days = ($anchor !== '' && $anchor < today()->toDateString())
                    ? (int) Carbon::parse($anchor)->diffInDays(today(), false)
                    : 0;

                return $row;
            });

        if ($results->isEmpty()) {
            return [];
        }

        $classes = CourseClass::query()
            ->with('course:id,total_lessons')
            ->whereIn('id', $results->pluck('class_id')->unique()->filter())
            ->get()
            ->keyBy('id');

        $studentIds = $results->pluck('student_id')->unique()->values()->all();
        $classIds = $results->pluck('class_id')->unique()->values()->all();

        $installmentOverdue = PaymentInstallment::query()
            ->where('status', InstallmentStatus::Overdue->value)
            ->whereNull('cancelled_at')
            ->whereIn('student_id', $studentIds)
            ->whereIn('course_class_id', $classIds)
            ->get(['student_id', 'course_class_id', 'amount'])
            ->groupBy(fn ($row) => $row->student_id.'-'.$row->course_class_id)
            ->map(fn ($rows) => round((float) $rows->sum('amount'), 2));

        // 课次结转（补录）只抵 already_covered，不决定收费轨道
        $lastPaidByEnrollment = Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->where('payment_method', '!=', 'carry')
            ->whereIn('student_id', $studentIds)
            ->whereIn('course_class_id', $classIds)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get(['student_id', 'course_class_id', 'billing_mode', 'lessons_purchased'])
            ->unique(fn (Payment $payment) => $payment->student_id.'-'.$payment->course_class_id)
            ->keyBy(fn (Payment $payment) => $payment->student_id.'-'.$payment->course_class_id);

        $openingLessonsByPair = StudentCreditLedger::query()
            ->where('type', 'opening')
            ->where('lessons_delta', '>', 0)
            ->whereIn('student_id', $studentIds)
            ->whereIn('course_id', $results->pluck('course_id')->unique()->values()->all())
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('student_credit_ledgers as reverses')
                    ->whereColumn('reverses.source_ledger_id', 'student_credit_ledgers.id')
                    ->where('reverses.type', 'adjust')
                    ->where('reverses.lessons_delta', '<', 0);
            })
            ->get(['student_id', 'course_id', 'lessons_delta'])
            ->groupBy(fn (StudentCreditLedger $row) => $row->student_id.'-'.$row->course_id)
            ->map(fn ($rows) => (int) $rows->sum('lessons_delta'));

        $rows = [];

        foreach ($results as $item) {
            $lessonCredit = (int) $item->lesson_credit;
            $lessonPrice = (float) $item->lesson_price;
            $courseClass = $classes->get($item->class_id);
            $enrollmentKey = $item->student_id.'-'.$item->class_id;
            $lastPaid = $lastPaidByEnrollment->get($enrollmentKey);
            $billingMode = $lastPaid !== null ? $lastPaid->billing_mode->value : BillingMode::Full->value;
            $lastLessonsPurchased = max(0, (int) ($lastPaid->lessons_purchased ?? 0));

            // 结算口径：|负余额| × 单价
            $attended = max(0, -$lessonCredit);
            $settlementLessons = $attended;
            $settlementAmount = Money::multiply($attended, $lessonPrice);
            $installmentDue = (float) ($installmentOverdue[$enrollmentKey] ?? 0);

            if ($billingMode === BillingMode::Lessons->value) {
                $suggestLessons = max(1, $lastLessonsPurchased > 0 ? $lastLessonsPurchased : 10);
                $billableLessons = $lessonCredit < 0 ? $suggestLessons : 0;
                $quoteUnpaid = Money::multiply($billableLessons, $lessonPrice);
                $pastAttended = 0;
                $leaveBefore = 0;
                $unmarkedPast = 0;
                $futureSched = 0;
                $alreadyCovered = $lastLessonsPurchased;
            } else {
                $student = new Student;
                $student->id = (int) $item->student_id;
                $anchor = $courseClass !== null
                    ? app(QuotingService::class)
                        ->anchorQuote($student, $courseClass, today()->toDateString(), $lessonPrice)
                    : [
                        'billable_lessons' => 0,
                        'original_amount' => 0.0,
                        'past_attended' => 0,
                        'leave_before' => 0,
                        'unmarked_past' => 0,
                        'future_sched' => 0,
                        'already_covered' => 0,
                    ];
                $billableLessons = (int) $anchor['billable_lessons'];
                $quoteUnpaid = round((float) $anchor['original_amount'], 2);
                $pastAttended = (int) $anchor['past_attended'];
                $leaveBefore = (int) $anchor['leave_before'];
                $unmarkedPast = (int) $anchor['unmarked_past'];
                $futureSched = (int) $anchor['future_sched'];
                $alreadyCovered = (int) $anchor['already_covered'];
            }

            $unpaidAmount = round(max($quoteUnpaid, $installmentDue), 2);

            $rows[] = [
                'student_id' => (int) $item->student_id,
                'student_name' => $item->student_name,
                'parent_name' => $item->parent_name,
                'parent_phone' => $item->parent_phone,
                'overdue_days' => (int) ($item->overdue_days ?? 0),
                'class_id' => (int) $item->class_id,
                'class_name' => $item->class_name,
                'course_id' => (int) $item->course_id,
                'course_name' => $item->course_name,
                'lesson_price' => round($lessonPrice, 2),
                'paid_amount' => (float) $item->paid_amount,
                'lesson_credit' => $lessonCredit,
                'billable_lessons' => $billableLessons,
                'past_attended' => $pastAttended,
                'leave_before' => $leaveBefore,
                'unmarked_past' => $unmarkedPast,
                'future_sched' => $futureSched,
                'already_covered' => $alreadyCovered,
                'opening_lessons' => (int) ($openingLessonsByPair[$item->student_id.'-'.$item->course_id] ?? 0),
                'unpaid_amount' => $unpaidAmount,
                'billing_mode' => $billingMode,
                'installment_overdue_amount' => $installmentDue,
                'settlement_lessons' => $settlementLessons,
                'settlement_amount' => $settlementAmount,
                'payment_status' => $item->payment_status,
                'enrolled_at' => $item->enrolled_at,
            ];
        }

        // 催费留痕摘要（Phase 6 通信域接线）
        $reminders = app(PaymentReminderService::class)
            ->summarizeForEnrollments(
                array_values(array_unique(array_map(fn (array $row) => $row['student_id'], $rows))),
                array_values(array_unique(array_map(fn (array $row) => $row['class_id'], $rows))),
            );

        foreach ($rows as &$row) {
            $summary = $reminders[$row['student_id'].'-'.$row['class_id']] ?? [
                'reminder_count' => 0,
                'last_reminded_at' => null,
                'promised_due_date' => null,
            ];
            $row['reminder_count'] = $summary['reminder_count'];
            $row['last_reminded_at'] = $summary['last_reminded_at'];
            $row['promised_due_date'] = $summary['promised_due_date'];
        }
        unset($row);

        return $rows;
    }

    /**
     * 汇总统计（总欠费/总结算/欠次分布）。
     *
     * @return array{total_unpaid_amount: float, total_settlement_amount: float, total_overdue_count: int, overdue_by_credit: array<string, int>}
     */
    public function statistics(): array
    {
        $rows = $this->overdueStudents();

        $byCredit = [
            '欠1-3次' => 0,
            '欠4-10次' => 0,
            '欠10次以上' => 0,
            '状态欠费无负课次' => 0,
        ];

        foreach ($rows as $row) {
            $credit = (int) $row['lesson_credit'];

            if ($credit >= 0) {
                $byCredit['状态欠费无负课次']++;
            } elseif ($credit >= -3) {
                $byCredit['欠1-3次']++;
            } elseif ($credit >= -10) {
                $byCredit['欠4-10次']++;
            } else {
                $byCredit['欠10次以上']++;
            }
        }

        return [
            'total_unpaid_amount' => round((float) array_sum(array_column($rows, 'unpaid_amount')), 2),
            'total_settlement_amount' => round((float) array_sum(array_column($rows, 'settlement_amount')), 2),
            'total_overdue_count' => count($rows),
            'overdue_by_credit' => $byCredit,
        ];
    }
}
