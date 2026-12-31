<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, ref } from 'vue';
import ReceiptCard from '@/components/billing/ReceiptCard.vue';
import RefundDialog from '@/components/billing/RefundDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type {
    BreadcrumbItem,
    PaymentDetail,
    PaymentRefundQuote,
} from '@/types';

const props = defineProps<{
    payment: PaymentDetail;
    canRefund?: boolean;
    refundQuote?: PaymentRefundQuote | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '缴费记录', href: '/admin/billing/payments' },
            { title: '缴费单详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const refundOpen = ref(false);

const refundTarget = computed(() => ({
    id: props.payment.id,
    studentName: props.payment.student.name,
    refundableLessons: props.refundQuote?.refundable_lessons ?? 0,
    consumedLessons: props.refundQuote?.consumed ?? 0,
    refundAmount: props.refundQuote?.refund_amount ?? 0,
}));

const submitRefund = (payload: {
    remark: string;
    removeFromClass: boolean;
}) => {
    router.post(
        `/admin/billing/payments/${props.payment.id}/refund`,
        {
            remark: payload.remark || null,
            remove_from_class: payload.removeFromClass,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                refundOpen.value = false;
            },
        },
    );
};
</script>

<template>
    <Head title="缴费单详情" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold tracking-tight">
                缴费单 #{{ payment.id }}
                <span
                    class="ml-2 rounded px-1.5 py-0.5 align-middle text-xs font-normal"
                    :class="{
                        'bg-emerald-100 text-emerald-700':
                            payment.status === 'paid',
                        'bg-gray-200 text-gray-600': payment.status !== 'paid',
                    }"
                >
                    {{ payment.status_label }}
                </span>
            </h1>
            <div class="flex items-center gap-2">
                <Button
                    v-if="canRefund"
                    variant="destructive"
                    @click="refundOpen = true"
                >
                    退费
                </Button>
                <Link href="/admin/billing/payments">
                    <Button variant="outline" size="sm" class="gap-1">
                        <ArrowLeft class="size-4" /> 返回列表
                    </Button>
                </Link>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <Card>
                <CardContent class="space-y-3 p-6 text-sm">
                    <div class="mb-2 font-medium">基本信息</div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">学员</span>
                        <span class="font-medium">{{
                            payment.student.name
                        }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">班级</span>
                        <span class="text-right">
                            {{ payment.course_class.name }}
                            <span
                                v-if="payment.course_class.course"
                                class="block text-xs text-muted-foreground"
                            >
                                {{ payment.course_class.course.name }}
                            </span>
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">计费方式</span>
                        <span>{{ payment.billing_mode_label }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">支付方式</span>
                        <span>{{ payment.payment_method_label }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">缴费日期</span>
                        <span class="tabular-nums">{{
                            payment.payment_date
                        }}</span>
                    </div>
                    <div
                        v-if="payment.transaction_no"
                        class="flex justify-between"
                    >
                        <span class="text-muted-foreground">流水号</span>
                        <span class="font-mono text-xs">{{
                            payment.transaction_no
                        }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">经办人</span>
                        <span>{{ payment.creator || '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">创建时间</span>
                        <span>{{ payment.created_at }}</span>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="space-y-3 p-6 text-sm">
                    <div class="mb-2 font-medium">费用明细</div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">包课次</span>
                        <span class="tabular-nums"
                            >{{ payment.package_lessons }} 节</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">本次购买</span>
                        <span class="tabular-nums"
                            >{{ payment.lessons_purchased }} 节</span
                        >
                    </div>
                    <div
                        v-if="payment.lessons_credited > 0"
                        class="flex justify-between"
                    >
                        <span class="text-muted-foreground">余额抵扣</span>
                        <span class="tabular-nums"
                            >{{ payment.lessons_credited }} 节</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">单价</span>
                        <span class="tabular-nums"
                            >¥{{ payment.unit_price.toFixed(2) }}/节</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">原价</span>
                        <span class="tabular-nums"
                            >¥{{ payment.original_amount.toFixed(2) }}</span
                        >
                    </div>
                    <div
                        v-if="payment.discount_amount > 0"
                        class="flex justify-between"
                    >
                        <span class="text-muted-foreground">优惠</span>
                        <span class="text-green-600 tabular-nums"
                            >-¥{{ payment.discount_amount.toFixed(2) }}</span
                        >
                    </div>
                    <div
                        class="flex justify-between border-t pt-3 text-base font-semibold"
                    >
                        <span>实收</span>
                        <span class="text-primary tabular-nums"
                            >¥{{ payment.final_amount.toFixed(2) }}</span
                        >
                    </div>
                    <div
                        v-if="payment.refunded_amount > 0"
                        class="flex justify-between text-destructive"
                    >
                        <span>已退</span>
                        <span class="tabular-nums"
                            >¥{{ payment.refunded_amount.toFixed(2) }}</span
                        >
                    </div>
                    <div
                        v-if="payment.remark"
                        class="border-t pt-3 text-muted-foreground"
                    >
                        备注：{{ payment.remark }}
                    </div>
                </CardContent>
            </Card>
        </div>
        <!-- 收据 -->
        <ReceiptCard :payment="payment" />

        <RefundDialog
            v-model:open="refundOpen"
            :payment="refundTarget"
            @submit="submitRefund"
        />
    </div>
</template>
