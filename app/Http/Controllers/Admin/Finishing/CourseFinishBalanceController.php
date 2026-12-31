<?php

namespace App\Http\Controllers\Admin\Finishing;

use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Finishing\Services\CourseFinishBalanceService;
use App\Domain\Scheduling\Models\CourseClass;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * 结课余额台账（老仓 CourseFinishBalanceController 移植；
 * 凭证展示并入 CashDaily 退款明细，无独立凭证路由）。
 */
class CourseFinishBalanceController extends Controller
{
    public function __construct(protected CourseFinishBalanceService $balances) {}

    public function index(Course $course): Response|RedirectResponse
    {
        $this->authorize('viewAny', CourseFinishReport::class);

        if ($course->status !== CourseStatus::Finished) {
            return redirect()
                ->route('admin.courses.show', $course)
                ->with('toast', ['type' => 'info', 'message' => '课程尚未结课，暂无余额台账']);
        }

        $rows = $course->finishBalances()
            ->with(['student:id,name', 'courseClass:id,name', 'targetClass.course:id,name', 'handler:id,name', 'refund:id,voucher_no,amount'])
            ->orderBy('id')
            ->get()
            ->map(function (CourseFinishBalance $balance): array {
                // 不可退课次构成：结转/补录（独立非现金 lot）与赠送（优惠）——
                // 口径：非现金 lot 的 remaining 全部归「结转/补录」；赠送只算现金 lot 内超出实购的部分
                $carry = (int) collect($balance->source_snapshot ?? [])
                    ->where('source_kind', 'noncash')
                    ->sum('remaining');

                return [
                    'id' => $balance->id,
                    'student_id' => $balance->student_id,
                    'student_name' => $balance->student?->name,
                    'class_name' => $balance->courseClass?->name,
                    'level' => $balance->level,
                    'lessons' => $balance->lessons,
                    'cash_lessons' => $balance->cash_lessons,
                    'noncash_lessons' => $balance->noncash_lessons,
                    'carry_lessons' => $carry,
                    'gift_lessons' => max(0, $balance->noncash_lessons - $carry),
                    'cash_amount' => (float) $balance->cash_amount,
                    'status' => $balance->status,
                    'target' => $balance->targetClass !== null
                        ? $balance->targetClass->course?->name.' - '.$balance->targetClass->name
                        : null,
                    'refund_voucher_no' => $balance->refund?->voucher_no,
                    'refund_amount' => $balance->refund !== null ? (float) $balance->refund->amount : null,
                    'handled_by' => $balance->handler?->name,
                    'handled_at' => $balance->handled_at?->format('Y-m-d H:i'),
                    'remark' => $balance->remark,
                ];
            });

        $targetClasses = CourseClass::query()
            ->with('course:id,name')
            ->where('status', 'active')
            ->where('course_id', '!=', $course->id)
            ->whereHas('course', fn ($query) => $query->where('status', CourseStatus::Active->value))
            ->orderBy('name')
            ->get(['id', 'name', 'course_id'])
            ->map(fn (CourseClass $class): array => [
                'id' => $class->id,
                'label' => $class->course !== null ? $class->course->name.' - '.$class->name : $class->name,
            ])
            ->values()
            ->all();

        return Inertia::render('finishing/Balances', [
            'course' => [
                'id' => $course->id,
                'name' => $course->name,
                'finished_at' => $course->finished_at?->format('Y-m-d H:i'),
            ],
            'balances' => $rows,
            'targetClasses' => $targetClasses,
            'refundMethods' => [
                ['value' => 'cash', 'label' => '现金'],
                ['value' => 'wechat', 'label' => '微信'],
                ['value' => 'alipay', 'label' => '支付宝'],
                ['value' => 'bank', 'label' => '银行转账'],
            ],
        ]);
    }

    public function transfer(Request $request, CourseFinishBalance $balance): RedirectResponse
    {
        $this->authorize('manageBalances', CourseFinishReport::class);

        $validated = $request->validate([
            'target_class_id' => ['required', 'integer', 'exists:course_classes,id'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->balances->transfer(
                $balance,
                (int) $validated['target_class_id'],
                (int) $request->user()->id,
                $validated['remark'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => '余额已全额转入目标班级']);
    }

    public function refund(Request $request, CourseFinishBalance $balance): RedirectResponse
    {
        $this->authorize('manageBalances', CourseFinishReport::class);

        $validated = $request->validate([
            'refund_method' => ['required', 'string', 'in:cash,wechat,alipay,bank'],
            'refund_date' => ['required', 'date'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $refund = $this->balances->refund(
                $balance,
                (string) $validated['refund_method'],
                (string) $validated['refund_date'],
                (int) $request->user()->id,
                $validated['remark'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        $message = $refund === null
            ? '纯非现金余额已冲正，未产生现金退款'
            : '已退款 ¥'.number_format((float) $refund->amount, 2).'，凭证 '.$refund->voucher_no;

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
