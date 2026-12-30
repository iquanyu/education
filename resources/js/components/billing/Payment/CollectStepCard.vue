<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MonthlySummary from '@/components/billing/Payment/MonthlySummary.vue';
import { usePaymentForm } from '@/components/billing/paymentForm';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type {
    PaymentCreateCourseDefaults,
    PaymentCreateOpenInstallment,
    PaymentCreateStudent,
    PickerOption,
} from '@/types';

defineProps<{
    student: PaymentCreateStudent | null;
    classLabel: string;
    courseDefaults: PaymentCreateCourseDefaults;
    methodOptions: PickerOption[];
    openMonthlyInstallments: PaymentCreateOpenInstallment[];
    isMonthly: boolean;
    isMonthlyCollect: boolean;
    selectedCollectInstallment: PaymentCreateOpenInstallment | null;
    monthlyPlanMonthCount: number;
    monthlyCollectableMonths: number;
    monthlyEstimatedAmount: number;
    monthlyEstimatedLessons: number;
    overrideAmount: boolean;
    needsNoPayment: boolean;
    quoteBlocked: boolean;
}>();

const emit = defineEmits<{
    (e: 'back'): void;
}>();

const form = usePaymentForm();
</script>

<template>
    <Card class="lg:col-span-2">
        <CardHeader>
            <CardTitle>{{ isMonthly ? '确认开通' : '收款' }}</CardTitle>
        </CardHeader>
        <CardContent class="space-y-4">
            <MonthlySummary
                v-if="isMonthly"
                :student-name="student?.name ?? null"
                :class-label="classLabel"
                :plan-months="monthlyPlanMonthCount"
                :collectable-months="monthlyCollectableMonths"
                :unit-price="courseDefaults.unitPrice"
                :estimated-amount="monthlyEstimatedAmount"
                :estimated-lessons="monthlyEstimatedLessons"
            />

            <div
                v-else-if="isMonthlyCollect"
                class="space-y-2 rounded-lg border bg-muted/30 p-3 text-sm"
            >
                <div class="flex justify-between">
                    <span class="text-muted-foreground">月份</span>
                    <span>
                        {{
                            selectedCollectInstallment
                                ? `第 ${selectedCollectInstallment.installment_no}/${selectedCollectInstallment.installment_count} 月`
                                : '—'
                        }}
                    </span>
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

            <template v-if="!isMonthly">
                <div class="space-y-2">
                    <Label>支付方式</Label>
                    <Select v-model="form.payment_method">
                        <SelectTrigger>
                            <SelectValue placeholder="选择支付方式" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem
                                    v-for="option in methodOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="form.errors.payment_method"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.payment_method }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>缴费日期</Label>
                    <Input type="date" v-model="form.payment_date" required />
                    <p
                        v-if="form.errors.payment_date"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.payment_date }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>流水号（可选）</Label>
                    <Input
                        v-model="form.transaction_no"
                        placeholder="银行/商户流水号"
                    />
                    <p
                        v-if="form.errors.transaction_no"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.transaction_no }}
                    </p>
                </div>
            </template>

            <div class="space-y-2">
                <Label
                    >备注<span v-if="overrideAmount" class="text-destructive"
                        >（手改实收必填）</span
                    ></Label
                >
                <Textarea v-model="form.remark" placeholder="备注" rows="3" />
                <p v-if="form.errors.remark" class="text-xs text-destructive">
                    {{ form.errors.remark }}
                </p>
            </div>

            <div class="flex justify-between gap-4 pt-2">
                <Button type="button" variant="outline" @click="emit('back')">
                    上一步
                </Button>
                <div class="flex gap-2">
                    <Link href="/admin/billing/payments">
                        <Button variant="outline" type="button">取消</Button>
                    </Link>
                    <Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            (isMonthlyCollect &&
                                (!form.installment_id ||
                                    openMonthlyInstallments.length === 0)) ||
                            (!isMonthly &&
                                !isMonthlyCollect &&
                                (needsNoPayment || quoteBlocked))
                        "
                    >
                        {{
                            isMonthlyCollect
                                ? '确认收款'
                                : isMonthly
                                  ? '开通月缴'
                                  : '确认缴费'
                        }}
                    </Button>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
