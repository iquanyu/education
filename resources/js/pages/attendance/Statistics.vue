<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download, PieChart } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
import { useBlobExport } from '@/composables/useBlobExport';

interface StatRow {
    studentId: number;
    studentName: string;
    expected: number;
    present: number;
    leave: number;
    makeup: number;
    attended: number;
    rate: number;
}

interface StatData {
    class: { id: number; name: string; courseName: string; status: string };
    dates: string[];
    rows: StatRow[];
    suspensionRanges: { startedOn: string; endedOn: string | null }[];
}

const props = defineProps<{
    data: StatData | null;
    filters: { class_id: number; date_from: string; date_to: string };
    classes: { value: number; label: string; courseName: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '教学日历', href: '/admin/attendance' },
            { title: '考勤统计', href: '/admin/attendance/statistics' },
        ] satisfies BreadcrumbItem[],
    },
});

const classId = ref(String(props.filters.class_id || '0'));
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);

const query = () => {
    const params: Record<string, string> = {};

    if (classId.value !== '0') params.class_id = classId.value;
    if (dateFrom.value) params.date_from = dateFrom.value;
    if (dateTo.value) params.date_to = dateTo.value;

    router.get('/admin/attendance/statistics', params);
};

const { isExporting, exportBlob } = useBlobExport();

const exportXlsx = () => {
    const params = new URLSearchParams();

    if (classId.value !== '0') params.set('class_id', classId.value);
    if (dateFrom.value) params.set('date_from', dateFrom.value);
    if (dateTo.value) params.set('date_to', dateTo.value);

    exportBlob(
        `/admin/attendance/statistics/export?${params.toString()}`,
        '考勤统计.xlsx',
    );
};

const rateClass = (rate: number) =>
    rate >= 90
        ? 'bg-emerald-100 text-emerald-700'
        : rate >= 70
          ? 'bg-amber-100 text-amber-700'
          : 'bg-red-100 text-red-700';

const totalExpected = computed(
    () => props.data?.rows.reduce((sum, row) => sum + row.expected, 0) ?? 0,
);
</script>

<template>
    <Head title="考勤统计" />

    <div class="space-y-4 p-4 sm:p-6">
        <!-- 筛选 -->
        <Card>
            <CardContent class="flex flex-wrap items-end gap-3 p-4 sm:p-6">
                <div class="grid min-w-52 gap-1">
                    <label class="text-xs text-muted-foreground">班级</label>
                    <Select v-model="classId">
                        <SelectTrigger>
                            <SelectValue placeholder="选择班级" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="c in classes"
                                :key="c.value"
                                :value="String(c.value)"
                            >
                                {{ c.courseName }} · {{ c.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-1">
                    <label class="text-xs text-muted-foreground" for="stat-from"
                        >从</label
                    >
                    <Input
                        id="stat-from"
                        v-model="dateFrom"
                        type="date"
                        class="w-40"
                    />
                </div>
                <div class="grid gap-1">
                    <label class="text-xs text-muted-foreground" for="stat-to"
                        >至</label
                    >
                    <Input
                        id="stat-to"
                        v-model="dateTo"
                        type="date"
                        class="w-40"
                    />
                </div>
                <Button size="sm" @click="query">查询</Button>
                <Button
                    v-if="data !== null"
                    variant="outline"
                    size="sm"
                    class="ml-auto gap-1"
                    :disabled="isExporting"
                    @click="exportXlsx"
                >
                    <Download class="size-4" /> 导出
                </Button>
            </CardContent>
        </Card>

        <!-- 空态 -->
        <Card v-if="data === null">
            <CardContent
                class="flex h-40 flex-col items-center justify-center gap-2 text-muted-foreground"
            >
                <PieChart class="size-8" />
                <p>选择班级后展示出勤统计</p>
            </CardContent>
        </Card>

        <template v-else>
            <p class="text-sm text-muted-foreground">
                {{ data.class.courseName }} · {{ data.class.name }} · 共
                {{ data.dates.length }} 个课次（区间内 ≤ 今天）
                <template v-if="totalExpected > 0">
                    · 应到合计 {{ totalExpected }} 人次
                </template>
                <span v-if="data.suspensionRanges.length > 0" class="ml-1">
                    （含停课区间：停课课次计入课表但不可点名）
                </span>
            </p>

            <Card>
                <CardContent class="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>学员</TableHead>
                                <TableHead>应到</TableHead>
                                <TableHead>出勤</TableHead>
                                <TableHead>请假</TableHead>
                                <TableHead>补课</TableHead>
                                <TableHead>出勤率</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="data.rows.length === 0">
                                <TableCell
                                    colspan="6"
                                    class="h-24 text-center text-muted-foreground"
                                >
                                    该班级在所选区间没有报名学员
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-for="row in data.rows"
                                :key="row.studentId"
                            >
                                <TableCell class="font-medium">
                                    {{ row.studentName }}
                                </TableCell>
                                <TableCell>{{ row.expected }}</TableCell>
                                <TableCell>{{ row.present }}</TableCell>
                                <TableCell>{{ row.leave }}</TableCell>
                                <TableCell>{{ row.makeup }}</TableCell>
                                <TableCell>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-xs"
                                        :class="rateClass(row.rate)"
                                    >
                                        {{ row.rate }}%
                                    </span>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </template>
    </div>
</template>
