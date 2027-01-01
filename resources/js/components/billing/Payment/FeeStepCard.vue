<script setup lang="ts">
import { Copy } from '@lucide/vue';
import { computed } from 'vue';
import AmountPad from '@/components/AmountPad.vue';
import MonthlySummary from '@/components/billing/Payment/MonthlySummary.vue';
import { usePaymentForm } from '@/components/billing/paymentForm';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type {
    PaymentCreateCourseClass,
    PaymentCreateCourseDefaults,
    PaymentCreateDiscount,
    PaymentCreateOpenInstallment,
    PaymentCreateQuote,
    PaymentCreateStudent,
} from '@/types';

const props = defineProps<{
    student: PaymentCreateStudent | null;
    courseClass: PaymentCreateCourseClass | null;
    courseDefaults: PaymentCreateCourseDefaults;
    lessonCredit: number;
    quote: PaymentCreateQuote;
    quoteFailed: boolean;
    quoteBlocked: boolean;
    billableLessons: number;
    lessonsCredited: number;
    suggestedAmount: number;
    discounts: PaymentCreateDiscount[];
    selectedDiscount: PaymentCreateDiscount | null;
    discountAmount: number;
    displayFinal: number;
    needsNoPayment: boolean;
    reminderBaseline: string;
    isMonthly: boolean;
    isMonthlyCollect: boolean;
    isLessons: boolean;
    selectedCollectInstallment: PaymentCreateOpenInstallment | null;
    monthlyPlanMonthCount: number;
    monthlyCollectableMonths: number;
    monthlyEstimatedAmount: number;
    monthlyEstimatedLessons: number;
}>();

const overrideAmount = defineModel<boolean>('overrideAmount', {
    required: true,
});
const finalAmountInput = defineModel<number | null>('finalAmountInput', {
    required: true,
});
const reminderDraft = defineModel<string>('reminderDraft', { required: true });

const emit = defineEmits<{
    (e: 'selectDiscount', discount: PaymentCreateDiscount | null): void;
    (e: 'copyReminder'): void;
    (e: 'back'): void;
    (e: 'next'): void;
}>();

const form = usePaymentForm();

const classLabel = computed(() =>
    props.courseClass
        ? `${props.courseClass.course.name} · ${props.courseClass.name}`
        : '—',
);

// 手改实收快捷金额：建议金额 + 各优惠后金额
const amountPresets = computed(() => {
    const values = new Set<number>();

    if (!props.quoteFailed) {
        values.add(props.suggestedAmount);
    }

    for (const discount of props.discounts) {
        values.add(discount.final_amount);
    }

    return [...values]
        .filter((value) => value > 0)
        .sort((a, b) => a - b)
        .slice(0, 3);
});
</script>

<template>
    <Card class="lg:col-span-2">
        <CardHeader>
            <CardTitle>{{
                isMonthlyCollect
                    ? '月份应收'
                    : isMonthly
                      ? '确认开通'
                      : '费用明细'
            }}</CardTitle>
        </CardHeader>
        <CardContent v-if="isMonthlyCollect" class="space-y-4 text-sm">
            <div class="space-y-2 rounded-lg border bg-muted/30 p-3">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">班级</span>
                    <span class="text-right">{{ classLabel }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">选中月份</span>
                    <span>
                        {{
                            selectedCollectInstallment
                                ? `第 ${selectedCollectInstallment.installment_no}/${selectedCollectInstallment.installment_count} 月`
                                : '—'
                        }}
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">到期日</span>
                    <span>{{
                        selectedCollectInstallment?.due_date || '—'
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">单价</span>
                    <span
                        >¥{{
                            Number(
                                selectedCollectInstallment?.unit_price ??
                                    courseDefaults.unitPrice,
                            ).toFixed(2)
                        }}/节</span
                    >
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">入账课次</span>
                    <span>{{ Number(form.lessons || 0) }} 节</span>
                </div>
                <div class="flex justify-between border-t pt-2 font-medium">
                    <span>实收</span>
                    <span>¥{{ Number(form.amount || 0).toFixed(2) }}</span>
                </div>
            </div>
            <div class="flex justify-between gap-4 pt-2">
                <Button type="button" variant="outline" @click="emit('back')">
                    上一步
                </Button>
                <Button type="button" @click="emit('next')"> 下一步 </Button>
            </div>
        </CardContent>
        <CardContent v-else-if="isMonthly" class="space-y-4 text-sm">
            <MonthlySummary
                :student-name="student?.name ?? null"
                :class-label="classLabel"
                :plan-months="monthlyPlanMonthCount"
                :collectable-months="monthlyCollectableMonths"
                :unit-price="courseDefaults.unitPrice"
                :estimated-amount="monthlyEstimatedAmount"
                :estimated-lessons="monthlyEstimatedLessons"
            />
            <div class="flex justify-between gap-4 pt-2">
                <Button type="button" variant="outline" @click="emit('back')">
                    上一步
                </Button>
                <Button type="button" @click="emit('next')"> 下一步 </Button>
            </div>
        </CardContent>
        <CardContent v-else class="space-y-4">
            <div class="rounded-lg border bg-muted/30 p-3 text-sm">
                <div class="flex justify-between py-1">
                    <span class="text-muted-foreground"
                        >本课课次<span v-if="courseClass?.course?.name"
                            >（{{ courseClass.course.name }}）</span
                        ></span
                    >
                    <span class="tabular-nums">{{ lessonCredit }} 课次</span>
                </div>
                <p v-if="isLessons" class="pb-1 text-xs text-muted-foreground">
                    购买课次按「约定节数 ×
                    单价」计价，不按考勤拆已上/请假。上方课次仅作参考（负数为已上未缴）。
                </p>
                <p v-else class="pb-1 text-xs text-muted-foreground">
                    只抵这一门课。负数为已上课、尚未缴费，不加价。
                </p>
                <template v-if="!isLessons">
                    <div class="flex justify-between py-1">
                        <span class="text-muted-foreground">已上</span>
                        <span class="tabular-nums"
                            >{{ quote.past_attended ?? 0 }} 课</span
                        >
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-muted-foreground">请假</span>
                        <span class="tabular-nums"
                            >{{ quote.leave_before ?? 0 }} 课</span
                        >
                    </div>
                    <div
                        v-if="(quote.already_covered ?? 0) > 0"
                        class="flex justify-between py-1"
                    >
                        <span class="text-muted-foreground">已缴覆盖</span>
                        <span class="tabular-nums"
                            >{{ quote.already_covered }} 课</span
                        >
                    </div>
                    <div
                        v-if="(quote.credit_pos ?? lessonsCredited) > 0"
                        class="flex justify-between py-1"
                    >
                        <span class="text-muted-foreground">余额抵扣</span>
                        <span class="tabular-nums"
                            >{{ quote.credit_pos ?? lessonsCredited }} 课</span
                        >
                    </div>
                </template>
                <div class="flex justify-between py-1">
                    <span class="text-muted-foreground">本次购买</span>
                    <span class="font-medium tabular-nums"
                        >{{ billableLessons }} 课</span
                    >
                </div>
                <div class="mt-2 flex justify-between border-t pt-2">
                    <span class="text-muted-foreground">建议金额</span>
                    <span
                        :class="[
                            'text-lg font-bold tabular-nums',
                            quoteBlocked
                                ? 'text-muted-foreground opacity-50'
                                : '',
                        ]"
                        >¥{{
                            quoteFailed ? '--' : suggestedAmount.toFixed(2)
                        }}</span
                    >
                </div>
            </div>

            <p
                v-if="quoteFailed"
                class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
            >
                报价失败，建议金额已失效，请调整参数后重试再提交。
            </p>

            <p
                v-if="needsNoPayment"
                class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                本课课次已够，不必缴费。要多买请提高目标课次，或勾选手改实收。
            </p>

            <div v-if="discounts.length > 0" class="space-y-2">
                <Label>选择优惠</Label>
                <div class="space-y-2">
                    <div
                        @click="emit('selectDiscount', null)"
                        :class="[
                            'cursor-pointer rounded-lg border p-3 transition-colors',
                            !selectedDiscount
                                ? 'border-primary bg-primary/5'
                                : 'hover:border-gray-300',
                        ]"
                    >
                        <div class="font-medium">不使用优惠</div>
                        <div class="text-sm text-muted-foreground">
                            按建议金额缴费
                        </div>
                    </div>
                    <div
                        v-for="discount in discounts"
                        :key="discount.id"
                        @click="emit('selectDiscount', discount)"
                        :class="[
                            'cursor-pointer rounded-lg border p-3 transition-colors',
                            selectedDiscount?.id === discount.id
                                ? 'border-primary bg-primary/5'
                                : 'hover:border-gray-300',
                        ]"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <div class="flex items-center gap-1.5">
                                    <span class="font-medium">{{
                                        discount.name
                                    }}</span>
                                    <span
                                        v-if="discount.is_personal"
                                        class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-700 dark:bg-amber-950/50 dark:text-amber-400"
                                    >
                                        个人·压倒公共规则
                                    </span>
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ discount.label }}
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-semibold text-green-600">
                                    -¥{{ discount.discount_amount.toFixed(2) }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    实付 ¥{{ discount.final_amount.toFixed(2) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <label class="flex cursor-pointer items-center gap-2 select-none">
                <input
                    v-model="overrideAmount"
                    type="checkbox"
                    class="size-4 rounded border border-input accent-primary"
                />
                <span class="text-sm font-medium">手改实收金额</span>
            </label>

            <div v-if="overrideAmount" class="max-w-sm space-y-2">
                <AmountPad
                    v-model="finalAmountInput"
                    :title="
                        student?.name
                            ? `实收金额（元）· ${student.name}`
                            : '实收金额（元）'
                    "
                    :presets="amountPresets"
                    :max="quoteFailed ? null : suggestedAmount * 2"
                    :hint="
                        quoteFailed
                            ? '报价失败，请手改并备注原因'
                            : '手改实收须在备注写明原因'
                    "
                />
                <p
                    v-if="form.errors.final_amount"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.final_amount }}
                </p>
            </div>

            <div class="border-t pt-4">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-muted-foreground">优惠金额</span>
                    <span class="text-lg tabular-nums"
                        >-¥{{ discountAmount.toFixed(2) }}</span
                    >
                </div>
                <div class="flex items-center justify-between">
                    <span class="font-semibold">实付金额</span>
                    <span class="text-2xl font-bold text-primary tabular-nums">
                        ¥{{ displayFinal.toFixed(2) }}
                    </span>
                </div>
            </div>

            <div v-if="reminderBaseline" class="space-y-2 border-t pt-4">
                <div class="flex items-center justify-between gap-2">
                    <Label>催费文案</Label>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('copyReminder')"
                    >
                        <Copy class="mr-1 h-4 w-4" />
                        复制
                    </Button>
                </div>
                <Textarea v-model="reminderDraft" rows="4" class="text-sm" />
            </div>

            <div class="flex justify-between gap-4 pt-2">
                <Button type="button" variant="outline" @click="emit('back')">
                    上一步
                </Button>
                <Button type="button" @click="emit('next')"> 下一步 </Button>
            </div>
        </CardContent>
    </Card>
</template>
