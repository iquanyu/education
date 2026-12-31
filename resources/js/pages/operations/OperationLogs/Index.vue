<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import type { BreadcrumbItem } from '@/types';

interface OperationLogEntry {
    id: number;
    module_label: string;
    action_label: string;
    description: string;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    created_at: string;
    user: { id: number; name: string } | null;
}

interface PaginatedLogs {
    data: OperationLogEntry[];
    current_page: number;
    last_page: number;
    total: number;
}

const props = defineProps<{
    logs: PaginatedLogs;
    modules: Record<string, string>;
    actions: Record<string, string>;
    filters: {
        module?: string;
        action?: string;
        date_from?: string;
        date_to?: string;
        keyword?: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '操作日志', href: '/admin/operation-logs' },
        ] satisfies BreadcrumbItem[],
    },
});

const filterState = reactive({
    keyword: props.filters.keyword ?? '',
    module: props.filters.module ?? 'all',
    action: props.filters.action ?? 'all',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

const applyFilter = (page = 1) => {
    router.get(
        '/admin/operation-logs',
        {
            keyword: filterState.keyword || undefined,
            module:
                filterState.module !== 'all' ? filterState.module : undefined,
            action:
                filterState.action !== 'all' ? filterState.action : undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            page,
        },
        { preserveState: true },
    );
};

// 常见日志字段中文名（未命中回退原字段名）
// 常见日志字段中文名（未命中回退原字段名）
const fieldLabels: Record<string, string> = {
    name: '名称',
    status: '状态',
    phone: '手机号',
    email: '邮箱',
    title: '职称',
    hourly_rate: '课时费',
    bio: '简介',
    grade: '年级',
    remark: '备注',
    sort: '排序',
    lessons_delta: '课次变动',
    results_count: '成绩条数',
    amount: '金额',
    lessons: '课次',
    due_date: '缴费截止日',
    drop_reason: '退班原因',
    course_finish_balances: '结课余额',
    student_finish_reports: '学员结课快照',
    payment_status: '缴费状态',
    status_value: '状态',
};

// 枚举原值 → 中文（日志里最常见的状态字串）
const enumLabels: Record<string, string> = {
    active: '在读',
    finished: '已结课',
    dropped: '已退班',
    trial: '试听',
    pending_payment: '待缴费',
    paid: '已缴费',
    overdue: '欠费',
    present: '出勤',
    leave: '请假',
    makeup: '补课',
};

// 无信息量字段直接过滤：id（内部主键）、值为空/null 的项
const isNoise = (key: string, value: unknown): boolean =>
    key === 'id' ||
    key.endsWith('_id') ||
    key === 'created_at' ||
    key === 'updated_at' ||
    value === null ||
    value === '' ||
    value === '空';

const fieldValue = (value: unknown): string => {
    if (typeof value === 'object' && value !== null) {
        const obj = value as Record<string, unknown>;
        return Object.keys(obj).length > 0
            ? `${Object.keys(obj).length} 项`
            : '空';
    }
    const str = String(value);
    return enumLabels[str] ?? str;
};

const formatValues = (values: Record<string, unknown> | null): string => {
    if (!values) {
        return '—';
    }

    const parts = Object.entries(values)
        .filter(([key, value]) => !isNoise(key, value))
        .slice(0, 8)
        .map(
            ([key, value]) =>
                `${fieldLabels[key] ?? key}: ${fieldValue(value)}`,
        );

    return parts.length > 0 ? parts.join(' · ') : '—';
};
</script>

<template>
    <Head title="操作日志" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">操作日志</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ logs.total }} 条审计记录
                </p>
            </div>
        </div>

        <Card>
            <CardContent class="p-4">
                <div class="flex flex-wrap gap-3">
                    <div class="w-[220px] space-y-1">
                        <Label>关键字</Label>
                        <Input
                            v-model="filterState.keyword"
                            placeholder="描述或模块"
                            @keyup.enter="applyFilter()"
                        />
                    </div>
                    <div class="w-[140px] space-y-1">
                        <Label>模块</Label>
                        <Select
                            :model-value="filterState.module"
                            @update:model-value="
                                (value) => {
                                    filterState.module = String(value ?? 'all');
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
                                    v-for="(label, value) in modules"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="w-[140px] space-y-1">
                        <Label>动作</Label>
                        <Select
                            :model-value="filterState.action"
                            @update:model-value="
                                (value) => {
                                    filterState.action = String(value ?? 'all');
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
                                    v-for="(label, value) in actions"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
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
                            <TableHead>时间</TableHead>
                            <TableHead>操作人</TableHead>
                            <TableHead>模块</TableHead>
                            <TableHead>动作</TableHead>
                            <TableHead>描述</TableHead>
                            <TableHead>值变化</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="logs.data.length === 0">
                            <TableCell
                                :colspan="6"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无操作日志
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="log in logs.data" :key="log.id">
                            <TableCell
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ log.created_at }}
                            </TableCell>
                            <TableCell class="font-medium">
                                {{ log.user?.name ?? '系统' }}
                            </TableCell>
                            <TableCell>
                                {{ log.module_label }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700"
                                >
                                    {{ log.action_label }}
                                </span>
                            </TableCell>
                            <TableCell class="max-w-72">
                                {{ log.description }}
                            </TableCell>
                            <TableCell
                                class="max-w-96 text-xs whitespace-normal text-muted-foreground"
                            >
                                <div v-if="log.old_values">
                                    旧：{{ formatValues(log.old_values) }}
                                </div>
                                <div v-if="log.new_values">
                                    新：{{ formatValues(log.new_values) }}
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div
            v-if="logs.last_page > 1"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>
                共 {{ logs.total }} 条 · 第 {{ logs.current_page }} /
                {{ logs.last_page }} 页
            </span>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="logs.current_page <= 1"
                    @click="applyFilter(logs.current_page - 1)"
                >
                    上一页
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="logs.current_page >= logs.last_page"
                    @click="applyFilter(logs.current_page + 1)"
                >
                    下一页
                </Button>
            </div>
        </div>
    </div>
</template>
