<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Landmark } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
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
import type { BreadcrumbItem } from '@/types';

interface LineRow {
    id: number;
    row_number: number;
    line_date: string;
    amount: number;
    transaction_no: string | null;
    payment_method: string | null;
    payment_method_label: string;
    counterparty: string | null;
    remark: string | null;
    match_status: string;
    match_status_label: string;
    match_note: string | null;
    matched_amount: number | null;
    payment: {
        id: number;
        student_name: string | null;
        final_amount: number;
        payment_date: string;
        transaction_no: string | null;
    } | null;
}

interface SystemOnlyRow {
    payment_id: number;
    student_name: string;
    amount: number;
    payment_date: string;
    payment_method: string;
    payment_method_label: string;
    transaction_no: string | null;
    status: string;
}

const props = defineProps<{
    reconciliation: {
        id: number;
        name: string;
        date_from: string;
        date_to: string;
        source_filename: string | null;
        line_count: number;
        matched_count: number;
        unmatched_count: number;
        ignored_count: number;
        system_only_count: number;
        bank_total: number;
        matched_total: number;
        imported_by_name: string | null;
        created_at: string | null;
    };
    lines: LineRow[];
    system_only: SystemOnlyRow[];
    candidate_payments: Array<{ id: number; label: string }>;
    filters: { status: string };
    status_options: Record<string, string>;
}>();

defineOptions({
    layout: {
        // 编译提升：defineOptions 不能引用 props，面包屑用静态标题
        breadcrumbs: [
            { title: '财务对账', href: '/admin/billing/reconciliations' },
            { title: '对账批次详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const statusFilter = ref(props.filters.status || 'all');
const matchingLineId = ref<number | null>(null);
const matchForm = useForm({
    payment_id: '',
    note: '',
});

const statusBadgeVariant = (status: string) => {
    if (status === 'matched') {
        return 'default';
    }

    if (status === 'ignored') {
        return 'secondary';
    }

    return 'destructive';
};

const applyStatusFilter = () => {
    router.get(
        `/admin/billing/reconciliations/${props.reconciliation.id}`,
        {
            status:
                statusFilter.value === 'all' ? undefined : statusFilter.value,
        },
        { preserveState: true, replace: true },
    );
};

const openMatch = (lineId: number) => {
    matchingLineId.value = lineId;
    matchForm.payment_id = '';
    matchForm.note = '';
    matchForm.clearErrors();
};

const submitMatch = () => {
    if (!matchingLineId.value) {
        return;
    }

    matchForm
        .transform((data) => ({
            payment_id: Number(data.payment_id),
            note: data.note || null,
        }))
        .post(
            `/admin/billing/reconciliation-lines/${matchingLineId.value}/match`,
            {
                onSuccess: () => {
                    matchingLineId.value = null;
                },
            },
        );
};

const ignoreLine = (lineId: number) => {
    router.post(`/admin/billing/reconciliation-lines/${lineId}/ignore`);
};

const unmatchLine = (lineId: number) => {
    router.post(`/admin/billing/reconciliation-lines/${lineId}/unmatch`);
};

const formatAmount = (value: number) => `¥${value.toFixed(2)}`;

const summaryCards = computed(() => [
    { label: '银行流水', value: String(props.reconciliation.line_count) },
    { label: '已匹配', value: String(props.reconciliation.matched_count) },
    { label: '未匹配', value: String(props.reconciliation.unmatched_count) },
    {
        label: '系统有银行无',
        value: String(props.reconciliation.system_only_count),
    },
    {
        label: '银行合计',
        value: formatAmount(props.reconciliation.bank_total),
    },
    {
        label: '已匹配合计',
        value: formatAmount(props.reconciliation.matched_total),
    },
]);
</script>

<template>
    <Head :title="reconciliation.name" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="flex items-center gap-2 text-lg font-semibold">
                    <Landmark class="size-5 text-muted-foreground" />
                    {{ reconciliation.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ reconciliation.date_from }} ~
                    {{ reconciliation.date_to }}
                    <template v-if="reconciliation.source_filename">
                        · {{ reconciliation.source_filename }}
                    </template>
                </p>
            </div>
            <Button variant="outline" as-child>
                <Link href="/admin/billing/reconciliations">返回列表</Link>
            </Button>
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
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

        <Card>
            <CardContent class="p-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-44 space-y-1">
                        <p class="text-xs text-muted-foreground">匹配状态</p>
                        <Select v-model="statusFilter">
                            <SelectTrigger>
                                <SelectValue placeholder="状态" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem
                                        v-for="(label, key) in status_options"
                                        :key="key"
                                        :value="key"
                                    >
                                        {{ label }}
                                    </SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </div>
                    <Button @click="applyStatusFilter">筛选</Button>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <div
                    v-if="lines.length === 0"
                    class="flex h-24 items-center justify-center text-sm text-muted-foreground"
                >
                    当前筛选无流水
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>#</TableHead>
                            <TableHead>日期</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>流水号</TableHead>
                            <TableHead>方式</TableHead>
                            <TableHead>对方</TableHead>
                            <TableHead>状态</TableHead>
                            <TableHead>系统缴费单</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="line in lines" :key="line.id">
                            <TableCell>{{ line.row_number }}</TableCell>
                            <TableCell>{{ line.line_date }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(line.amount) }}
                            </TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ line.transaction_no || '—' }}
                            </TableCell>
                            <TableCell>
                                {{ line.payment_method_label }}
                            </TableCell>
                            <TableCell>
                                {{ line.counterparty || '—' }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        statusBadgeVariant(line.match_status)
                                    "
                                >
                                    {{ line.match_status_label }}
                                </Badge>
                                <p
                                    v-if="line.match_note"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ line.match_note }}
                                </p>
                            </TableCell>
                            <TableCell>
                                <template v-if="line.payment">
                                    <Link
                                        :href="`/admin/billing/payments/${line.payment.id}`"
                                        class="text-sm hover:text-primary"
                                    >
                                        #{{ line.payment.id }}
                                        {{ line.payment.student_name }}
                                    </Link>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            formatAmount(
                                                line.payment.final_amount,
                                            )
                                        }}
                                        · {{ line.payment.payment_date }}
                                    </p>
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex flex-col items-end gap-2">
                                    <template
                                        v-if="line.match_status === 'unmatched'"
                                    >
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="openMatch(line.id)"
                                        >
                                            手工匹配
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            @click="ignoreLine(line.id)"
                                        >
                                            忽略
                                        </Button>
                                    </template>
                                    <Button
                                        v-else
                                        size="sm"
                                        variant="ghost"
                                        @click="unmatchLine(line.id)"
                                    >
                                        取消
                                    </Button>

                                    <div
                                        v-if="matchingLineId === line.id"
                                        class="w-64 space-y-2 rounded-md border p-2 text-left"
                                    >
                                        <Select v-model="matchForm.payment_id">
                                            <SelectTrigger>
                                                <SelectValue
                                                    placeholder="选择缴费单"
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectGroup>
                                                    <SelectItem
                                                        v-for="item in candidate_payments"
                                                        :key="item.id"
                                                        :value="String(item.id)"
                                                    >
                                                        {{ item.label }}
                                                    </SelectItem>
                                                </SelectGroup>
                                            </SelectContent>
                                        </Select>
                                        <Input
                                            v-model="matchForm.note"
                                            placeholder="备注（可选）"
                                        />
                                        <p
                                            v-if="matchForm.errors.payment_id"
                                            class="text-xs text-destructive"
                                        >
                                            {{ matchForm.errors.payment_id }}
                                        </p>
                                        <div class="flex gap-2">
                                            <Button
                                                size="sm"
                                                :disabled="matchForm.processing"
                                                @click="submitMatch"
                                            >
                                                确认
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                @click="matchingLineId = null"
                                            >
                                                关闭
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <div class="p-4 text-sm font-medium">
                    系统有、银行流水无（{{ system_only.length }}）
                </div>
                <div
                    v-if="system_only.length === 0"
                    class="flex h-16 items-center justify-center text-sm text-muted-foreground"
                >
                    区间内缴费单均已覆盖
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>缴费单</TableHead>
                            <TableHead>学员</TableHead>
                            <TableHead>日期</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>方式</TableHead>
                            <TableHead>流水号</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="row in system_only"
                            :key="row.payment_id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/billing/payments/${row.payment_id}`"
                                    class="hover:text-primary"
                                >
                                    #{{ row.payment_id }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ row.student_name }}</TableCell>
                            <TableCell>{{ row.payment_date }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(row.amount) }}
                            </TableCell>
                            <TableCell>
                                {{ row.payment_method_label }}
                            </TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ row.transaction_no || '—' }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
