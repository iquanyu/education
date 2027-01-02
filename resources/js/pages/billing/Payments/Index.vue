<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CreditCard, AlertTriangle, Plus } from '@lucide/vue';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Empty,
    EmptyContent,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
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
import type { BreadcrumbItem, PaymentListEntry, PickerOption } from '@/types';

interface PaginatedPayments {
    data: PaymentListEntry[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const props = defineProps<{
    payments: PaginatedPayments;
    filters: {
        status: string | null;
        payment_method: string | null;
        date_from: string | null;
        date_to: string | null;
        keyword: string | null;
    };
    statusOptions: PickerOption[];
    methodOptions: PickerOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '缴费记录', href: '/admin/billing/payments' },
        ] satisfies BreadcrumbItem[],
    },
});

const statusBadgeClass: Record<string, string> = {
    paid: 'bg-emerald-100 text-emerald-700',
    pending: 'bg-amber-100 text-amber-700',
    refunded: 'bg-gray-200 text-gray-600',
};

const methodBadgeClass: Record<string, string> = {
    cash: 'bg-blue-100 text-blue-700',
    wechat: 'bg-green-100 text-green-700',
    alipay: 'bg-sky-100 text-sky-700',
    bank: 'bg-violet-100 text-violet-700',
    carry: 'bg-gray-200 text-gray-600',
};

// 本地筛选态（null → 后端「不过滤」；「all」哨兵值只在 UI 层）
const filterState = reactive({
    keyword: props.filters.keyword ?? '',
    status: props.filters.status ?? 'all',
    payment_method: props.filters.payment_method ?? 'all',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

const applyFilter = (page = 1) => {
    router.get(
        '/admin/billing/payments',
        {
            keyword: filterState.keyword || undefined,
            status:
                filterState.status !== 'all' ? filterState.status : undefined,
            payment_method:
                filterState.payment_method !== 'all'
                    ? filterState.payment_method
                    : undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            page,
        },
        { preserveState: true },
    );
};
</script>

<template>
    <Head title="缴费记录" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">缴费记录</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ payments.total }} 笔
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Link href="/admin/billing/overdue">
                    <Button variant="outline" size="sm">
                        <AlertTriangle class="mr-2 h-4 w-4 text-amber-500" />
                        欠费名单
                    </Button>
                </Link>
                <Link href="/admin/billing/payments/create">
                    <Button size="sm">
                        <Plus class="mr-2 h-4 w-4" />
                        新增缴费
                    </Button>
                </Link>
            </div>
        </div>

        <Card>
            <CardContent class="p-4">
                <div class="flex flex-wrap gap-3">
                    <div class="w-[200px] space-y-1">
                        <Label>学员</Label>
                        <Input
                            v-model="filterState.keyword"
                            placeholder="学员姓名"
                            @keyup.enter="applyFilter()"
                        />
                    </div>
                    <div class="w-[130px] space-y-1">
                        <Label>状态</Label>
                        <Select
                            :model-value="filterState.status"
                            @update:model-value="
                                (value) => {
                                    filterState.status = String(value ?? 'all');
                                    applyFilter();
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="全部" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部</SelectItem>
                                <SelectItem
                                    v-for="option in statusOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="w-[130px] space-y-1">
                        <Label>支付方式</Label>
                        <Select
                            :model-value="filterState.payment_method"
                            @update:model-value="
                                (value) => {
                                    filterState.payment_method = String(
                                        value ?? 'all',
                                    );
                                    applyFilter();
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="全部" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部</SelectItem>
                                <SelectItem
                                    v-for="option in methodOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="w-[160px] space-y-1">
                        <Label>日期起</Label>
                        <Input
                            v-model="filterState.date_from"
                            type="date"
                            @change="applyFilter()"
                        />
                    </div>
                    <div class="w-[160px] space-y-1">
                        <Label>日期止</Label>
                        <Input
                            v-model="filterState.date_to"
                            type="date"
                            @change="applyFilter()"
                        />
                    </div>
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
                            <TableHead>课次</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>方式</TableHead>
                            <TableHead>日期</TableHead>
                            <TableHead>状态</TableHead>
                            <TableHead class="w-[56px]"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="payments.data.length === 0">
                            <TableCell colspan="8" class="p-0">
                                <Empty class="border-0 py-12">
                                    <EmptyHeader>
                                        <EmptyMedia
                                            variant="icon"
                                            class="bg-primary/10 text-primary"
                                        >
                                            <CreditCard class="size-5" />
                                        </EmptyMedia>
                                        <EmptyTitle>暂无缴费记录</EmptyTitle>
                                        <EmptyDescription>
                                            缴费登记后在此展示
                                        </EmptyDescription>
                                    </EmptyHeader>
                                </Empty>
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="payment in payments.data"
                            :key="payment.id"
                        >
                            <TableCell class="font-medium">
                                {{ payment.student.name }}
                            </TableCell>
                            <TableCell>
                                {{ payment.course_class.name }}
                                <span
                                    class="ml-1 text-xs text-muted-foreground"
                                >
                                    ({{ payment.billing_mode_label }})
                                </span>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ payment.lessons_purchased }} 节
                                <span
                                    v-if="payment.lessons_credited > 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    （含余额抵扣
                                    {{ payment.lessons_credited }}）
                                </span>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                ¥{{ payment.final_amount.toFixed(2) }}
                                <span
                                    v-if="payment.discount_amount > 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    （已优惠 -¥{{
                                        payment.discount_amount.toFixed(2)
                                    }}）
                                </span>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        methodBadgeClass[payment.payment_method]
                                    "
                                >
                                    {{ payment.payment_method_label }}
                                </span>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ payment.payment_date }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="statusBadgeClass[payment.status]"
                                >
                                    {{ payment.status_label }}
                                </span>
                            </TableCell>
                            <TableCell class="text-right">
                                <Link
                                    :href="`/admin/billing/payments/${payment.id}`"
                                    class="text-xs text-primary hover:underline"
                                >
                                    详情
                                </Link>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div
            v-if="payments.last_page > 1"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>
                共 {{ payments.total }} 笔 · 第 {{ payments.current_page }} /
                {{ payments.last_page }} 页
            </span>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="payments.current_page <= 1"
                    @click="applyFilter(payments.current_page - 1)"
                >
                    上一页
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="payments.current_page >= payments.last_page"
                    @click="applyFilter(payments.current_page + 1)"
                >
                    下一页
                </Button>
            </div>
        </div>
    </div>
</template>
