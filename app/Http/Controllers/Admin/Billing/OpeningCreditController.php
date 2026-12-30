<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Services\OpeningCreditService;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 补录课次（学员详情 OpeningCreditDialog 提交；老仓 StudentController::storeOpeningCredit 移植）。
 */
class OpeningCreditController extends Controller
{
    public function __construct(
        protected OpeningCreditService $openingCredits,
    ) {}

    public function store(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('update', $student);

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['lessons', 'amount'])],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'lessons' => ['required_if:mode,lessons', 'nullable', 'integer', 'min:1'],
            'amount' => ['required_if:mode,amount', 'nullable', 'numeric', 'min:0.01'],
            'unit_price' => ['required_if:mode,amount', 'nullable', 'numeric', 'min:0.01'],
            'payment_date' => ['nullable', 'date'],
            'remark' => ['required', 'string', 'max:1000'],
        ], [
            'course_id.required' => '请选择课程',
            'lessons.required_if' => '请填写课次数量',
            'lessons.min' => '课次数量至少为 1',
            'amount.required_if' => '请填写缴费金额',
            'unit_price.required_if' => '请填写课次单价',
            'remark.required' => '请填写备注说明（结转来源）',
        ]);

        $paymentDate = (string) ($validated['payment_date'] ?? today()->toDateString());

        if ($validated['mode'] === 'lessons') {
            $payment = $this->openingCredits->storeByLessons(
                $student,
                (int) $validated['course_id'],
                (int) $validated['lessons'],
                (string) $validated['remark'],
                $paymentDate,
                $request->user(),
            );
            $lessons = (int) $validated['lessons'];
        } else {
            $result = $this->openingCredits->storeByAmount(
                $student,
                (int) $validated['course_id'],
                (float) $validated['amount'],
                (float) $validated['unit_price'],
                (string) $validated['remark'],
                $paymentDate,
                $request->user(),
            );
            $payment = $result['payment'];
            $lessons = $result['lessons'];
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => "已补录 {$lessons} 课次（课次结转单 #{$payment->id}，不计今日现金）",
        ]);
    }
}
