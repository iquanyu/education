<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Banknote, Download, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useBlobExport } from '@/composables/useBlobExport';
import type { BreadcrumbItem } from '@/types';

interface MethodRow {
    method: string;
    method_label: string;
    count: number;
    total: number;
    percentage: number;
}

interface CashierRow {
    cashier_id: number | null;
    cashier_name: string;
    count: number;
    total: number;
}

interface PaymentRow {
    id: number;
    student_name: string;
    class_name: string;
    amount: number;
    payment_method: string;
    payment_method_label: string;
    transaction_no: string | null;
    cashier_name: string;
    created_at: string | null;
}

interface RefundRow {
    id: number;
    voucher_no: string;
    payment_id: number | null;
    student_name: string;
    amount: number;
    refund_method: string;
    refund_method_label: string;
    cashier_name: string;
}

const props = defineProps<{
    report: {
        date: string;
        summary: {
            payment_count: number;
            payment_total: number;
            refund_count: number;
            refund_total: number;
            net_total: number;
            carry_count: number;
            carry_total: number;
        };
        by_method: MethodRow[];
        by_cashier: CashierRow[];
        payments: PaymentRow[];
        carry_payments: PaymentRow[];
        refunds: RefundRow[];
        cashiers: Array<{ id: number; name: string }>;
    };
    filters: {
        date: string;
        cashier_id: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '收费日报', href: '/admin/billing/cash-daily' },
        ] satisfies BreadcrumbItem[],
    },
});

const { isExporting, exportBlob } = useBlobExport();

const filters = ref({
    date: props.filters.date,
    cashier_id: props.filters.cashier_id || 'all',
});

const applyFilters = () => {
    router.get(
        '/admin/billing/cash-daily',
        {
            date: filters.value.date,
            cashier_id:
                filters.value.cashier_id === 'all'
                    ? undefined
                    : filters.value.cashier_id,
        },
        { preserveState: true },
    );
};

const printPage = () => window.print();

const exportReport = () => {
    const query = new URLSearchParams({ date: filters.value.date });

    if (filters.value.cashier_id !== 'all') {
        query.set('cashier_id', filters.value.cashier_id);
    }

    exportBlob(
        `/admin/billing/cash-daily/export?${query.toString()}`,
        `收费日报_${filters.value.date}.xlsx`,
    );
};

const formatAmount = (value: number) => `¥${value.toFixed(2)}`;

const summaryCards = computed(() => [
    { label: '收款笔数', value: String(props.report.summary.payment_count) },
    {
        label: '收款合计',
        value: formatAmount(props.report.summary.payment_total),
    },
    {
        label: '退款合计',
        value: formatAmount(props.report.summary.refund_total),
    },
    { label: '净收', value: formatAmount(props.report.summary.net_total) },
]);
</script>

<template>
    <Head :title="`收费日报 ${report.date}`" />

    <div class="space-y-6 p-6 print:p-0">
        <div class="flex items-center justify-between print:hidden">
            <div>
                <h1 class="flex items-center gap-2 text-lg font-semibold">
                    <Banknote class="size-5 text-muted-foreground" />
                    收费日报 / 收银交班
                </h1>
                <p class="text-sm text-muted-foreground">
                    按收款日汇总：{{ report.date }}
                </p>
            </div>
            <div class="flex gap-2">
                <Button variant="outline" @click="printPage">
                    <Printer class="size-4" /> 打印
                </Button>
                <Button
                    variant="outline"
                    :disabled="isExporting"
                    @click="exportReport"
                >
                    <Download class="size-4" /> 导出
                </Button>
            </div>
        </div>

        <Card class="print:hidden">
            <CardContent class="p-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-44 space-y-1">
                        <p class="text-xs text-muted-foreground">收款日期</p>
                        <Input type="date" v-model="filters.date" />
                    </div>
                    <div class="w-48 space-y-1">
                        <p class="text-xs text-muted-foreground">收银员</p>
                        <Select v-model="filters.cashier_id">
                            <SelectTrigger>
                                <SelectValue placeholder="全部" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="all">全部</SelectItem>
                                    <SelectItem
                                        v-for="cashier in report.cashiers"
                                        :key="cashier.id"
                                        :value="String(cashier.id)"
                                    >
                                        {{ cashier.name }}
                                    </SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </div>
                    <Button @click="applyFilters">查询</Button>
                </div>
            </CardContent>
        </Card>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Card v-for="card in summaryCards" :key="card.label">
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">
                        {{ card.label }}
                    </div>
                    <div class="text-lg font-semibold tabular-nums">
                        {{ card.value }}
                    </div>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <Card>
                <CardContent class="p-0">
                    <div class="p-4 text-sm font-medium">支付方式构成</div>
                    <div
                        v-if="report.by_method.length === 0"
                        class="flex h-16 items-center justify-center text-sm text-muted-foreground"
                    >
                        当日无收款
                    </div>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead>方式</TableHead>
                                <TableHead>笔数</TableHead>
                                <TableHead>金额</TableHead>
                                <TableHead>占比</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in report.by_method"
                                :key="row.method"
                            >
                                <TableCell>{{ row.method_label }}</TableCell>
                                <TableCell class="tabular-nums">
                                    {{ row.count }}
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    {{ formatAmount(row.total) }}
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    {{ row.percentage }}%
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-0">
                    <div class="p-4 text-sm font-medium">收银员汇总</div>
                    <div
                        v-if="report.by_cashier.length === 0"
                        class="flex h-16 items-center justify-center text-sm text-muted-foreground"
                    >
                        当日无收款
                    </div>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead>收银员</TableHead>
                                <TableHead>笔数</TableHead>
                                <TableHead>金额</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in report.by_cashier"
                                :key="row.cashier_id ?? 'none'"
                            >
                                <TableCell>{{ row.cashier_name }}</TableCell>
                                <TableCell class="tabular-nums">
                                    {{ row.count }}
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    {{ formatAmount(row.total) }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-0">
                <div class="p-4 text-sm font-medium">
                    收款明细（{{ report.payments.length }}）
                </div>
                <div
                    v-if="report.payments.length === 0"
                    class="flex h-16 items-center justify-center text-sm text-muted-foreground"
                >
                    当日无收款记录
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>单号</TableHead>
                            <TableHead>学员</TableHead>
                            <TableHead>班级</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>方式</TableHead>
                            <TableHead>流水号</TableHead>
                            <TableHead>收银员</TableHead>
                            <TableHead>录入</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="payment in report.payments"
                            :key="payment.id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/billing/payments/${payment.id}`"
                                    class="hover:text-primary print:no-underline"
                                >
                                    #{{ payment.id }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ payment.student_name }}</TableCell>
                            <TableCell>{{ payment.class_name }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(payment.amount) }}
                            </TableCell>
                            <TableCell>
                                {{ payment.payment_method_label }}
                            </TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ payment.transaction_no || '—' }}
                            </TableCell>
                            <TableCell>{{ payment.cashier_name }}</TableCell>
                            <TableCell>{{
                                payment.created_at || '—'
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Card v-if="report.carry_payments.length > 0" class="border-dashed">
            <CardContent class="p-0">
                <div class="p-4 text-sm font-medium">
                    课次结转（{{ report.carry_payments.length }}，不计实收
                    {{ formatAmount(report.summary.carry_total) }}）
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>单号</TableHead>
                            <TableHead>学员</TableHead>
                            <TableHead>班级</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>收银员</TableHead>
                            <TableHead>录入</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="payment in report.carry_payments"
                            :key="payment.id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/billing/payments/${payment.id}`"
                                    class="hover:text-primary print:no-underline"
                                >
                                    #{{ payment.id }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ payment.student_name }}</TableCell>
                            <TableCell>{{ payment.class_name }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(payment.amount) }}
                            </TableCell>
                            <TableCell>{{ payment.cashier_name }}</TableCell>
                            <TableCell>{{
                                payment.created_at || '—'
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Card v-if="report.refunds.length > 0">
            <CardContent class="p-0">
                <div class="p-4 text-sm font-medium">
                    退款明细（{{ report.refunds.length }}）
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>凭证</TableHead>
                            <TableHead>学员</TableHead>
                            <TableHead>原缴费单</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>方式</TableHead>
                            <TableHead>操作人</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="refund in report.refunds"
                            :key="refund.id"
                        >
                            <TableCell>{{ refund.voucher_no }}</TableCell>
                            <TableCell>{{ refund.student_name }}</TableCell>
                            <TableCell>
                                <Link
                                    v-if="refund.payment_id"
                                    :href="`/admin/billing/payments/${refund.payment_id}`"
                                    class="hover:text-primary print:no-underline"
                                >
                                    #{{ refund.payment_id }}
                                </Link>
                                <span v-else>结课余额退款</span>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(refund.amount) }}
                            </TableCell>
                            <TableCell>
                                {{ refund.refund_method_label }}
                            </TableCell>
                            <TableCell>{{ refund.cashier_name }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
