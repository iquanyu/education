<script setup lang="ts">
import { Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { PaymentDetail } from '@/types';

/**
 * 缴费收据卡（Kokonut Receipt Printer 的静态精简版——不做撕纸物理动画）：
 * 热敏小票质感（等宽字体 + 虚线 + 上下锯齿边 + 凭证条码），配打印样式只打收据区。
 */

const props = withDefaults(
    defineProps<{
        payment: PaymentDetail;
        merchant?: string;
    }>(),
    {
        merchant: '课栈',
    },
);

/** 凭证号条码：确定性宽度数组（固定值保证 SSR 与客户端渲染一致） */
const BAR_WIDTHS = [
    2, 1, 3, 1, 2, 2, 1, 3, 1, 1, 2, 3, 2, 1, 1, 2, 3, 1, 2, 1, 3, 2, 1, 1, 2,
    3, 1, 2, 2, 1, 3, 1, 2, 1, 3,
];

const money = (value: number): string => value.toFixed(2);

const receiptNo = (): string => {
    const id = String(props.payment.id).padStart(6, '0');

    return `P${id}`;
};

const print = () => {
    window.print();
};

const dashedLine = '- '.repeat(20);
</script>

<template>
    <div class="print-area">
        <div class="not-print flex items-center justify-between">
            <Button variant="outline" size="sm" @click="print">
                <Printer class="mr-2 h-4 w-4" />
                打印收据
            </Button>
        </div>

        <div
            class="mx-auto mt-4 w-72 bg-card px-5 py-6 font-mono text-[11px] leading-[16px] text-foreground shadow-[0_1px_2px_rgb(0_0_0/0.06),0_8px_24px_-12px_rgb(0_0_0/0.25)] print:shadow-none"
        >
            <!-- 收据主体 -->
            <p class="text-center text-xs font-semibold tracking-[0.2em]">
                {{ merchant.toUpperCase() }}
            </p>
            <p class="mt-2 text-center text-zinc-500 dark:text-zinc-400">
                {{ payment.payment_date }}
            </p>
            <p class="text-center text-zinc-500 dark:text-zinc-400">
                NO. {{ receiptNo() }}
            </p>

            <p class="my-2 text-center text-zinc-400 dark:text-zinc-500">
                {{ dashedLine }}
            </p>

            <div class="space-y-1">
                <div class="flex justify-between">
                    <span>学员</span>
                    <span>{{ payment.student.name }}</span>
                </div>
                <div class="flex justify-between">
                    <span>班级</span>
                    <span class="max-w-40 truncate">{{
                        payment.course_class.name
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span>方式</span>
                    <span>{{ payment.payment_method_label }}</span>
                </div>
                <div class="flex justify-between">
                    <span>状态</span>
                    <span>{{ payment.status_label }}</span>
                </div>
            </div>

            <p class="my-2 text-center text-zinc-400 dark:text-zinc-500">
                {{ dashedLine }}
            </p>

            <div class="space-y-1">
                <div class="flex justify-between">
                    <span>原价</span>
                    <span>¥{{ money(payment.original_amount) }}</span>
                </div>
                <div
                    class="flex justify-between text-zinc-500 dark:text-zinc-400"
                >
                    <span>优惠</span>
                    <span>-¥{{ money(payment.discount_amount) }}</span>
                </div>
                <div
                    v-if="payment.lessons_purchased > 0"
                    class="flex justify-between text-zinc-500 dark:text-zinc-400"
                >
                    <span>购买课次</span>
                    <span>{{ payment.lessons_purchased }} 节</span>
                </div>
            </div>

            <p class="my-2 text-center text-zinc-400 dark:text-zinc-500">
                {{ dashedLine }}
            </p>

            <div
                class="flex items-baseline justify-between text-[13px] font-semibold"
            >
                <span>实收</span>
                <span class="tabular-nums"
                    >¥{{ money(payment.final_amount) }}</span
                >
            </div>
            <div
                v-if="payment.refunded_amount > 0"
                class="mt-1 flex justify-between text-zinc-500 dark:text-zinc-400"
            >
                <span>已退</span>
                <span>-¥{{ money(payment.refunded_amount) }}</span>
            </div>

            <!-- 凭证号条码 -->
            <div class="mt-4 flex h-9 items-center justify-center gap-px">
                <span
                    v-for="(width, index) in BAR_WIDTHS"
                    :key="index"
                    class="h-full bg-foreground"
                    :style="{ width: `${width}px` }"
                    :class="index % 2 === 0 ? '' : 'opacity-0'"
                />
            </div>
            <p class="mt-1 text-center text-zinc-400 dark:text-zinc-500">
                凭证 {{ receiptNo() }}
            </p>
            <p
                v-if="payment.transaction_no"
                class="text-center text-zinc-400 dark:text-zinc-500"
            >
                流水 {{ payment.transaction_no }}
            </p>

            <p class="mt-3 text-center text-zinc-400 dark:text-zinc-500">
                谢谢惠顾
            </p>
        </div>
    </div>
</template>

<style scoped>
.print-area :global(.not-print) {
    display: flex;
}

@media print {
    /* 只打印收据：隐藏页面其余内容 */
    body * {
        visibility: hidden;
    }

    .print-area,
    .print-area * {
        visibility: visible;
    }

    .print-area {
        position: absolute;
        inset-inline: 0;
        top: 0;
    }

    .print-area :global(.not-print) {
        display: none !important;
    }
}
</style>
