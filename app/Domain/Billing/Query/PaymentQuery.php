<?php

namespace App\Domain\Billing\Query;

use App\Domain\Billing\Data\BillingMode;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Scheduling\Models\CourseClass;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 缴费单读侧（老仓 PaymentController index/show 投影移植）。
 */
class PaymentQuery
{
    /**
     * 缴费单列表（筛选：状态/支付方式/日期段/学员关键字）。
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Payment::query()
            ->with(['student:id,name', 'courseClass:id,name', 'discountRule:id,name,discount_type,discount_value'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($method = $request->input('payment_method')) {
            $query->where('payment_method', $method);
        }

        if ($from = $request->input('date_from')) {
            $query->where('payment_date', '>=', $from);
        }

        // date cast 半开区间（纪律 #13：date 列存 'Y-m-d 00:00:00'，< 次日才可靠）
        if ($to = $request->input('date_to')) {
            $query->where('payment_date', '<', Carbon::parse($to)->toImmutable()->addDay());
        }

        if ($keyword = trim((string) $request->input('keyword'))) {
            $query->whereHas('student', fn ($q) => $q->where('name', 'like', "%{$keyword}%"));
        }

        if ($classId = $request->input('course_class_id')) {
            $query->where('course_class_id', $classId);
        }

        return $query
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (Payment $payment) => $this->listRow($payment));
    }

    /**
     * 班级详情 PaymentsTab 投影。
     *
     * @return list<array<string, mixed>>
     */
    public function forClass(CourseClass $class): array
    {
        $rows = Payment::query()
            ->where('course_class_id', $class->id)
            ->with(['student:id,name', 'discountRule:id,name,discount_type,discount_value'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Payment $payment) => $this->listRow($payment))
            ->all();

        return array_values($rows);
    }

    /**
     * 缴费单详情页投影。
     *
     * @return array<string, mixed>
     */
    public function detail(Payment $payment): array
    {
        $payment->load(['student:id,name', 'courseClass.course:id,name', 'creator:id,name']);

        return [
            'id' => $payment->id,
            'student' => [
                'id' => $payment->student->id ?? $payment->student_id,
                'name' => $payment->student->name ?? "已删除学员 #{$payment->student_id}",
            ],
            'course_class' => [
                'id' => $payment->courseClass->id ?? $payment->course_class_id,
                'name' => $payment->courseClass->name ?? "已删除班级 #{$payment->course_class_id}",
                'course' => $payment->courseClass->course !== null ? [
                    'id' => $payment->courseClass->course->id,
                    'name' => $payment->courseClass->course->name,
                ] : null,
            ],
            'package_lessons' => $payment->package_lessons,
            'lessons_purchased' => $payment->lessons_purchased,
            'lessons_credited' => $payment->lessons_credited,
            'unit_price' => (float) $payment->unit_price,
            'original_amount' => (float) $payment->original_amount,
            'discount_type' => $payment->discount_type,
            'discount_amount' => (float) $payment->discount_amount,
            'final_amount' => (float) $payment->final_amount,
            'refunded_amount' => (float) ($payment->refunded_amount ?? 0),
            'payment_method' => $payment->payment_method->value,
            'payment_method_label' => $payment->payment_method->label(),
            'transaction_no' => $payment->transaction_no,
            'payment_date' => $payment->payment_date->format('Y-m-d'),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'billing_mode' => $payment->billing_mode->value,
            'billing_mode_label' => $payment->billing_mode->label(),
            'remark' => $payment->remark,
            'creator' => $payment->creator?->name,
            'created_at' => $payment->created_at->format('Y-m-d H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function listRow(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'student' => [
                'id' => $payment->student->id ?? $payment->student_id,
                'name' => $payment->student->name ?? "已删除学员 #{$payment->student_id}",
            ],
            'course_class' => [
                'id' => $payment->courseClass->id ?? $payment->course_class_id,
                'name' => $payment->courseClass->name ?? "已删除班级 #{$payment->course_class_id}",
            ],
            'package_lessons' => $payment->package_lessons,
            'lessons_purchased' => $payment->lessons_purchased,
            'lessons_credited' => $payment->lessons_credited,
            'unit_price' => (float) $payment->unit_price,
            'original_amount' => (float) $payment->original_amount,
            'discount_amount' => (float) $payment->discount_amount,
            'final_amount' => (float) $payment->final_amount,
            'discount_rule' => $payment->discountRule !== null ? [
                'id' => $payment->discountRule->id,
                'name' => $payment->discountRule->name,
            ] : null,
            'payment_method' => $payment->payment_method->value,
            'payment_method_label' => $payment->payment_method->label(),
            'billing_mode' => $payment->billing_mode->value,
            'billing_mode_label' => $payment->billing_mode->label(),
            'transaction_no' => $payment->transaction_no,
            'payment_date' => $payment->payment_date->format('Y-m-d'),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
        ];
    }

    /**
     * 选项投影（筛选下拉）。
     *
     * @return list<array{value: string, label: string}>
     */
    public function methodOptions(): array
    {
        $rows = collect(PaymentMethod::cases())
            ->map(fn (PaymentMethod $method) => [
                'value' => $method->value,
                'label' => $method->label(),
            ])
            ->all();

        return array_values($rows);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function statusOptions(): array
    {
        $rows = collect(PaymentStatus::cases())
            ->map(fn (PaymentStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])
            ->all();

        return array_values($rows);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function billingModeOptions(): array
    {
        $rows = collect(BillingMode::cases())
            ->map(fn (BillingMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ])
            ->all();

        return array_values($rows);
    }
}
