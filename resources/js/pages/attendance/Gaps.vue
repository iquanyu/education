<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { AlertCircle, ClipboardX, Download } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';
import { useBlobExport } from '@/composables/useBlobExport';

interface GapRow {
    date: string;
    classId: number;
    className: string;
    courseName: string;
    studentId: number;
    studentName: string;
    parentName: string | null;
    parentPhone: string | null;
    remark?: string | null;
}

const props = defineProps<{
    unmarked: GapRow[];
    leaves: GapRow[];
    summary: { unmarkedCount: number; leaveCount: number };
    filters: { from: string; to: string; tab: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '教学日历', href: '/admin/attendance' },
            { title: '漏点名', href: '/admin/attendance/gaps' },
        ] satisfies BreadcrumbItem[],
    },
});

const tab = computed(() => props.filters.tab);
const rows = computed(() =>
    tab.value === 'leave' ? props.leaves : props.unmarked,
);

const applyFilter = () => {
    const from = (document.getElementById('gap-from') as HTMLInputElement)
        ?.value;
    const to = (document.getElementById('gap-to') as HTMLInputElement)?.value;

    router.get(
        '/admin/attendance/gaps',
        {
            from: from || props.filters.from,
            to: to || props.filters.to,
            tab: tab.value,
        },
        { preserveState: false },
    );
};

const switchTab = (next: 'unmarked' | 'leave') => {
    router.get('/admin/attendance/gaps', { ...props.filters, tab: next });
};

const { isExporting, exportBlob } = useBlobExport();

const exportXlsx = () => {
    exportBlob(
        `/admin/attendance/gaps/export?tab=${tab.value}&from=${props.filters.from}&to=${props.filters.to}`,
        `漏点名报告_${tab.value}_${props.filters.from}_${props.filters.to}.xlsx`,
    );
};

const goRollCall = (row: GapRow) => {
    router.get(
        `/admin/attendance/roll-call?class_id=${row.classId}&date=${row.date}`,
    );
};
</script>

<template>
    <Head title="漏点名" />

    <div class="space-y-4 p-4 sm:p-6">
        <!-- 筛选 + 双 Tab -->
        <Card>
            <CardContent class="flex flex-wrap items-end gap-3 p-4 sm:p-6">
                <div class="grid gap-1">
                    <label class="text-xs text-muted-foreground" for="gap-from"
                        >从</label
                    >
                    <Input
                        id="gap-from"
                        type="date"
                        :default-value="filters.from"
                        class="w-40"
                    />
                </div>
                <div class="grid gap-1">
                    <label class="text-xs text-muted-foreground" for="gap-to"
                        >至</label
                    >
                    <Input
                        id="gap-to"
                        type="date"
                        :default-value="filters.to"
                        class="w-40"
                    />
                </div>
                <Button size="sm" @click="applyFilter">查询</Button>

                <div class="ml-auto flex gap-2">
                    <Button
                        :variant="tab === 'unmarked' ? 'default' : 'outline'"
                        size="sm"
                        class="gap-1"
                        @click="switchTab('unmarked')"
                    >
                        <ClipboardX class="size-4" />
                        漏点（{{ summary.unmarkedCount }}）
                    </Button>
                    <Button
                        :variant="tab === 'leave' ? 'default' : 'outline'"
                        size="sm"
                        class="gap-1"
                        @click="switchTab('leave')"
                    >
                        <AlertCircle class="size-4" />
                        请假（{{ summary.leaveCount }}）
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="gap-1"
                        :disabled="isExporting"
                        @click="exportXlsx"
                    >
                        <Download class="size-4" /> 导出
                    </Button>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>日期</TableHead>
                            <TableHead>课程 / 班级</TableHead>
                            <TableHead>学员</TableHead>
                            <TableHead>家长</TableHead>
                            <TableHead v-if="tab === 'leave'">备注</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="rows.length === 0">
                            <TableCell
                                :colspan="tab === 'leave' ? 6 : 5"
                                class="h-24 text-center text-muted-foreground"
                            >
                                {{
                                    tab === 'leave'
                                        ? '所选区间没有请假记录'
                                        : '所选区间没有漏点名的课次'
                                }}
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="row in rows"
                            :key="`${row.classId}-${row.studentId}-${row.date}`"
                        >
                            <TableCell>{{ row.date }}</TableCell>
                            <TableCell>
                                {{ row.courseName }} · {{ row.className }}
                            </TableCell>
                            <TableCell>{{ row.studentName }}</TableCell>
                            <TableCell class="text-sm text-muted-foreground">
                                {{ row.parentName || '—' }}
                                {{ row.parentPhone || '' }}
                            </TableCell>
                            <TableCell
                                v-if="tab === 'leave'"
                                class="max-w-48 truncate text-xs text-muted-foreground"
                            >
                                {{ row.remark || '—' }}
                            </TableCell>
                            <TableCell
                                v-if="tab === 'unmarked'"
                                class="text-right"
                            >
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    @click="goRollCall(row)"
                                >
                                    去点名
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
