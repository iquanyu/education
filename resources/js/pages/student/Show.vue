<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BookOpen, GraduationCap, User } from '@lucide/vue';
import {
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { computed } from 'vue';
import { Line } from 'vue-chartjs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Tooltip,
    Legend,
);

interface ExamResultRow {
    exam_id: number;
    exam_name: string;
    exam_display_name: string;
    exam_date: string;
    exam_type: string;
    score: string;
    total_score: string;
    percentage: number;
    grade_label: string;
    trend: string;
    remark: string | null;
}

const props = defineProps<{
    student: {
        id: number;
        name: string;
        gender: string | null;
        birth_date: string | null;
        age: number | null;
        school_name: string | null;
        grade: string | null;
        class_name: string | null;
        community_name: string | null;
        address: string | null;
        parent_name: string | null;
        parent_phone: string | null;
        parent_relation: string | null;
        source: string;
        remark: string | null;
        tag: string;
    };
    enrollments: {
        id: number;
        course_class_id: number;
        class_name: string;
        course_name: string;
        payment_status: string;
        enrolled_at: string | null;
    }[];
    examResults: ExamResultRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员管理', href: '/admin/students' },
            { title: '学员详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const trendData = computed(() => ({
    labels: props.examResults.map((row) => row.exam_date),
    datasets: [
        {
            label: '得分率 %',
            data: props.examResults.map((row) => row.percentage),
            borderColor: 'rgba(59, 130, 246, 0.9)',
            backgroundColor: 'rgba(59, 130, 246, 0.2)',
            tension: 0.25,
            pointRadius: 3,
            fill: true,
        },
    ],
}));

const trendOptions = {
    responsive: true,
    maintainAspectRatio: false,
    scales: {
        y: {
            min: 0,
            max: 100,
            ticks: {
                callback: (value: string | number) => `${value}%`,
            },
        },
    },
    plugins: {
        legend: { display: false },
    },
};

const trendLabel = (trend: string): string => {
    const labels: Record<string, string> = {
        up: '上升',
        down: '下降',
        stable: '持平',
    };

    return labels[trend] ?? '—';
};

const trendClass = (trend: string): string => {
    const classes: Record<string, string> = {
        up: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
        down: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
        stable: 'bg-muted text-muted-foreground',
    };

    return classes[trend] ?? classes.stable;
};

const profileRows = computed(() => [
    { label: '性别', value: props.student.gender ?? '—' },
    { label: '出生日期', value: props.student.birth_date ?? '—' },
    {
        label: '年龄',
        value: props.student.age !== null ? `${props.student.age} 岁` : '—',
    },
    { label: '就读学校', value: props.student.school_name ?? '—' },
    {
        label: '年级班级',
        value:
            [props.student.grade, props.student.class_name]
                .filter(Boolean)
                .join(' ') || '—',
    },
    { label: '所在小区', value: props.student.community_name ?? '—' },
    { label: '住址', value: props.student.address ?? '—' },
    {
        label: '家长',
        value:
            [
                props.student.parent_name,
                props.student.parent_relation,
                props.student.parent_phone,
            ]
                .filter(Boolean)
                .join(' · ') || '—',
    },
    { label: '来源', value: props.student.source },
    { label: '备注', value: props.student.remark ?? '—' },
]);
</script>

<template>
    <Head :title="`学员详情 - ${student.name}`" />

    <div class="space-y-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10"
                >
                    <User class="h-6 w-6 text-primary" />
                </div>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ student.name }}
                    </h1>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        <Badge variant="secondary">{{ student.tag }}</Badge>
                        <span
                            v-if="student.grade"
                            class="text-sm text-muted-foreground"
                        >
                            {{ student.grade
                            }}{{
                                student.class_name
                                    ? ` ${student.class_name}`
                                    : ''
                            }}
                        </span>
                    </div>
                </div>
            </div>
            <Link href="/admin/students">
                <Button variant="outline" size="sm">返回列表</Button>
            </Link>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">档案</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div
                            v-for="row in profileRows"
                            :key="row.label"
                            class="flex items-baseline justify-between gap-3 border-b pb-2 text-sm last:border-b-0 sm:border-b-0"
                        >
                            <dt class="shrink-0 text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd
                                class="min-w-0 truncate text-right font-medium"
                                :title="row.value"
                            >
                                {{ row.value }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <BookOpen class="h-4 w-4" />
                        在读班级
                        <span class="text-sm font-normal text-muted-foreground">
                            {{ enrollments.length }} 个
                        </span>
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="enrollments.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        暂无在读班级
                    </p>
                    <div v-else class="space-y-2">
                        <Link
                            v-for="enrollment in enrollments"
                            :key="enrollment.id"
                            :href="`/admin/classes/${enrollment.course_class_id}`"
                            class="flex items-center justify-between gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/50"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium">
                                    {{ enrollment.class_name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ enrollment.course_name }}
                                    {{
                                        enrollment.enrolled_at
                                            ? ` · ${enrollment.enrolled_at} 报名`
                                            : ''
                                    }}
                                </p>
                            </div>
                            <Badge variant="outline">{{
                                enrollment.payment_status
                            }}</Badge>
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <GraduationCap class="h-4 w-4" />
                    考试成绩
                    <span class="text-sm font-normal text-muted-foreground">
                        {{ examResults.length }} 条
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-6">
                <div
                    v-if="examResults.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    暂无成绩记录
                </div>
                <template v-else>
                    <div class="h-56">
                        <Line :data="trendData" :options="trendOptions" />
                    </div>

                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="bg-muted/50 hover:bg-muted/50">
                                    <TableHead class="font-semibold"
                                        >考试</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >日期</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >类型</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >成绩</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >得分率</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >等级</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >趋势</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >备注</TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in [...examResults].reverse()"
                                    :key="row.exam_id"
                                >
                                    <TableCell class="font-medium">
                                        <Link
                                            :href="`/admin/exams/${row.exam_id}`"
                                            class="hover:underline"
                                        >
                                            {{ row.exam_display_name }}
                                        </Link>
                                    </TableCell>
                                    <TableCell class="tabular-nums">{{
                                        row.exam_date
                                    }}</TableCell>
                                    <TableCell>{{ row.exam_type }}</TableCell>
                                    <TableCell class="tabular-nums">
                                        <span class="font-semibold">{{
                                            row.score
                                        }}</span>
                                        <span class="text-muted-foreground">
                                            / {{ row.total_score }}</span
                                        >
                                    </TableCell>
                                    <TableCell class="tabular-nums"
                                        >{{ row.percentage }}%</TableCell
                                    >
                                    <TableCell>{{ row.grade_label }}</TableCell>
                                    <TableCell>
                                        <span
                                            class="rounded px-1.5 py-0.5 text-xs"
                                            :class="trendClass(row.trend)"
                                        >
                                            {{ trendLabel(row.trend) }}
                                        </span>
                                    </TableCell>
                                    <TableCell>{{
                                        row.remark || '—'
                                    }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </template>
            </CardContent>
        </Card>
    </div>
</template>
