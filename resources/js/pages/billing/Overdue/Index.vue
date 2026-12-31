<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Banknote, Phone } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import PhoneLink from '@/components/PhoneLink.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface OverdueEntry {
    student_id: number;
    student_name: string;
    parent_name: string | null;
    parent_phone: string | null;
    overdue_days: number;
    class_id: number;
    class_name: string;
    course_name: string;
    lesson_price: number;
    paid_amount: number;
    lesson_credit: number;
    billable_lessons: number;
    past_attended: number;
    leave_before: number;
    unmarked_past: number;
    future_sched: number;
    already_covered: number;
    opening_lessons: number;
    unpaid_amount: number;
    billing_mode: string;
    installment_overdue_amount: number;
    settlement_lessons: number;
    settlement_amount: number;
    payment_status: string;
    enrolled_at: string | null;
    last_reminded_at: string | null;
}

interface OverdueStats {
    total_unpaid_amount: number;
    total_settlement_amount: number;
    total_overdue_count: number;
    overdue_by_credit: Record<string, number>;
}

const props = defineProps<{
    overdue: OverdueEntry[];
    statistics: OverdueStats;
    filters: { keyword: string | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '欠费名单', href: '/admin/billing/overdue' },
        ] satisfies BreadcrumbItem[],
    },
});

const filterState = reactive({
    keyword: props.filters.keyword ?? '',
});

const applyFilter = () => {
    router.get(
        '/admin/billing/overdue',
        { keyword: filterState.keyword || undefined },
        { preserveState: true },
    );
};
</script>

<template>
    <Head title="欠费名单" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="flex items-center gap-2 text-lg font-semibold">
                <AlertTriangle class="size-5 text-amber-500" />
                欠费名单
            </h1>
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">欠费人数</div>
                    <div class="text-2xl font-bold tabular-nums">
                        {{ statistics.total_overdue_count }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">应收合计</div>
                    <div
                        class="text-2xl font-bold text-destructive tabular-nums"
                    >
                        ¥{{ statistics.total_unpaid_amount.toFixed(2) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">
                        按已上课结算合计
                    </div>
                    <div class="text-2xl font-bold tabular-nums">
                        ¥{{ statistics.total_settlement_amount.toFixed(2) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">欠次分布</div>
                    <div class="mt-1 space-y-0.5 text-xs">
                        <div
                            v-for="(
                                count, label
                            ) in statistics.overdue_by_credit"
                            :key="label"
                            class="flex justify-between"
                        >
                            <span>{{ label }}</span>
                            <span class="font-medium tabular-nums">{{
                                count
                            }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-4">
                <div class="max-w-xs space-y-1">
                    <Label>学员姓名</Label>
                    <Input
                        v-model="filterState.keyword"
                        placeholder="搜索学员..."
                        @keyup.enter="applyFilter"
                    />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>班级</TableHead>
                            <TableHead>课次余额</TableHead>
                            <TableHead>口径拆解</TableHead>
                            <TableHead>月缴逾期</TableHead>
                            <TableHead>结算口径</TableHead>
                            <TableHead>催费</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="overdue.length === 0">
                            <TableCell
                                colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                没有欠费学员
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="row in overdue" :key="row.student_id">
                            <TableCell>
                                <div class="font-medium">
                                    {{ row.student_name }}
                                </div>
                                <div
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <Phone class="size-3" />
                                    {{ row.parent_name || '—' }}
                                </div>
                                <div class="flex items-center gap-1.5 text-xs">
                                    <PhoneLink
                                        compact
                                        :phone="row.parent_phone"
                                    />
                                    <span
                                        v-if="row.overdue_days > 0"
                                        class="rounded px-1.5 py-0.5 text-[11px] tabular-nums"
                                        :class="
                                            row.overdue_days >= 30
                                                ? 'bg-red-100 text-red-700 dark:bg-red-950/50 dark:text-red-400'
                                                : 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400'
                                        "
                                    >
                                        逾期 {{ row.overdue_days }} 天
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell>
                                <div>{{ row.class_name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.course_name }} · 已缴 ¥{{
                                        row.paid_amount.toFixed(2)
                                    }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="font-medium tabular-nums"
                                    :class="
                                        row.lesson_credit < 0
                                            ? 'text-destructive'
                                            : ''
                                    "
                                >
                                    {{ row.lesson_credit }}
                                </span>
                            </TableCell>
                            <TableCell class="text-xs">
                                <div v-if="row.billing_mode === 'lessons'">
                                    购课轨 · 已缴覆盖
                                    {{ row.already_covered }} 节
                                </div>
                                <template v-else>
                                    <div>
                                        已上 {{ row.past_attended }} · 请假
                                        {{ row.leave_before }} · 未点名
                                        {{ row.unmarked_past }}
                                    </div>
                                    <div class="text-muted-foreground">
                                        已缴覆盖 {{ row.already_covered }} 节
                                        <span v-if="row.opening_lessons > 0">
                                            · 补录
                                            {{ row.opening_lessons }} 节
                                        </span>
                                    </div>
                                </template>
                            </TableCell>
                            <TableCell>
                                <span
                                    v-if="row.installment_overdue_amount > 0"
                                    class="text-destructive tabular-nums"
                                >
                                    ¥{{
                                        row.installment_overdue_amount.toFixed(
                                            2,
                                        )
                                    }}
                                </span>
                                <span v-else class="text-muted-foreground">
                                    —
                                </span>
                            </TableCell>
                            <TableCell>
                                <div
                                    v-if="row.settlement_lessons > 0"
                                    class="tabular-nums"
                                >
                                    {{ row.settlement_lessons }} 节 · ¥{{
                                        row.settlement_amount.toFixed(2)
                                    }}
                                </div>
                                <span v-else class="text-muted-foreground">
                                    —
                                </span>
                                <div
                                    v-if="row.unpaid_amount > 0"
                                    class="text-xs font-medium text-destructive"
                                >
                                    应收 ¥{{ row.unpaid_amount.toFixed(2) }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <TooltipProvider :delay-duration="200">
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <Link
                                                :href="`/admin/billing/payments/create?student_id=${row.student_id}&course_class_id=${row.class_id}`"
                                            >
                                                <Button
                                                    size="sm"
                                                    aria-label="去缴费，结清欠课"
                                                >
                                                    <Banknote class="h-4 w-4" />
                                                </Button>
                                            </Link>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            去缴费（结清欠课）
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
