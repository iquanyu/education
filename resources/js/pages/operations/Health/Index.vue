<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface HealthStudent {
    student_id: number;
    student_name: string;
    parent_phone: string | null;
    flags: string[];
    flag_count: number;
    min_lesson_credit: number | null;
    attendance_rate: number | null;
    leave_count: number;
    session_count: number;
    present_count: number;
    overdue_amount: number;
}

const props = defineProps<{
    students: HealthStudent[];
    summary: Record<string, number>;
    scope: string;
    thresholds: Record<string, string | number>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员健康度', href: '/admin/student-health' },
        ] satisfies BreadcrumbItem[],
    },
});

const flagLabels: Record<string, string> = {
    overdue: '欠费',
    low_credit: '低课时',
    low_attendance: '低出勤',
    high_leave: '高请假',
};

const flagBadgeClass: Record<string, string> = {
    overdue: 'bg-red-100 text-red-700',
    low_credit: 'bg-amber-100 text-amber-700',
    low_attendance: 'bg-orange-100 text-orange-700',
    high_leave: 'bg-violet-100 text-violet-700',
};

const scopeOptions = [
    { value: 'days30', label: '近 30 天' },
    { value: 'term', label: '本期' },
];

const currentScope = computed(
    () =>
        scopeOptions.find((option) => option.value === props.scope)?.label ??
        props.scope,
);
</script>

<template>
    <Head title="学员健康度" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    学员健康度
                </h1>
                <p class="text-sm text-muted-foreground">
                    预警 {{ summary.total ?? 0 }} 人 · 欠费
                    {{ summary.overdue ?? 0 }} · 低课时
                    {{ summary.low_credit ?? 0 }} · 低出勤
                    {{ summary.low_attendance ?? 0 }} · 高请假
                    {{ summary.high_leave ?? 0 }}（{{ currentScope }}）
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    v-for="option in scopeOptions"
                    :key="option.value"
                    class="rounded border px-3 py-1.5 text-sm"
                    :class="
                        scope === option.value
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                    @click="
                        router.get(
                            '/admin/student-health',
                            { scope: option.value },
                            { preserveState: true },
                        )
                    "
                >
                    {{ option.label }}
                </button>
            </div>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>预警</TableHead>
                            <TableHead>课时余额</TableHead>
                            <TableHead>出勤率</TableHead>
                            <TableHead>请假</TableHead>
                            <TableHead>欠费金额</TableHead>
                            <TableHead>家长电话</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="students.length === 0">
                            <TableCell
                                :colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无预警学员
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="student in students"
                            :key="student.student_id"
                        >
                            <TableCell class="font-medium">
                                <Link
                                    :href="`/admin/students/${student.student_id}`"
                                    class="hover:underline"
                                >
                                    {{ student.student_name }}
                                </Link>
                            </TableCell>
                            <TableCell>
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="flag in student.flags"
                                        :key="flag"
                                        class="rounded px-1.5 py-0.5 text-xs"
                                        :class="flagBadgeClass[flag]"
                                    >
                                        {{ flagLabels[flag] ?? flag }}
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{
                                    student.min_lesson_credit === null
                                        ? '—'
                                        : `${student.min_lesson_credit} 节`
                                }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{
                                    student.attendance_rate === null
                                        ? '—'
                                        : `${Math.round(
                                              student.attendance_rate * 100,
                                          )}%（${student.present_count}/${student.session_count}）`
                                }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ student.leave_count }} 次
                            </TableCell>
                            <TableCell
                                class="tabular-nums"
                                :class="
                                    student.overdue_amount > 0
                                        ? 'text-red-600'
                                        : ''
                                "
                            >
                                <template v-if="student.overdue_amount > 0">
                                    ¥{{ student.overdue_amount.toFixed(2) }}
                                </template>
                                <template v-else>—</template>
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ student.parent_phone ?? '—' }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
