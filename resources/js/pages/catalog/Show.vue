<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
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
import { Badge } from '@/components/ui/badge';
import type { BreadcrumbItem } from '@/types';

interface ClassEntry {
    id: number;
    name: string;
    teacher_name: string | null;
    time_range: string;
    class_dates: string[];
    status: string;
}

const props = defineProps<{
    course: {
        id: number;
        name: string;
        description: string | null;
        lesson_price: number;
        total_lessons: number;
        total_price: number;
        status: string;
        is_enrollable: boolean;
        start_date: string | null;
        end_date: string | null;
        classes: ClassEntry[];
        finished_at: string | null;
        finished_by_name: string | null;
        active_students: number;
        total_revenue: number;
        finishSummary: {
            settled_students: number;
            collected_amount: number;
            historical_debt_students: number;
            historical_debt_amount: number;
            balance_students: number;
            balance_lessons: number;
            balance_cash_amount: number;
            voided_schedules: number;
            canceled_installments: number;
            completed_makeups: number;
        } | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '课程管理', href: '/admin/courses' },
            { title: '课程详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const statusLabel: Record<string, string> = {
    active: '开课中',
    finished: '已结课',
};

const statusBadgeClass: Record<string, string> = {
    active: 'bg-emerald-100 text-emerald-700',
    finished: 'bg-gray-200 text-gray-600',
};
</script>

<template>
    <Head :title="course.name" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ course.name }}
                    <span
                        class="ml-2 rounded px-1.5 py-0.5 text-xs"
                        :class="
                            statusBadgeClass[course.status] ?? 'bg-gray-100'
                        "
                    >
                        {{ statusLabel[course.status] ?? course.status }}
                    </span>
                </h1>
                <p class="text-sm text-muted-foreground">
                    ¥{{ course.lesson_price }}/节 · 共
                    {{ course.total_lessons }} 节 · 总价 ¥{{
                        course.total_price
                    }}
                    <span v-if="course.finished_at">
                        · {{ course.finished_at }} 由
                        {{ course.finished_by_name ?? '—' }} 结课
                    </span>
                </p>
            </div>
            <Link href="/admin/courses">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回课程列表
                </Button>
            </Link>
        </div>

        <Card v-if="course.description">
            <CardContent class="p-4 text-sm text-muted-foreground">
                {{ course.description }}
            </CardContent>
        </Card>

        <!-- 经营汇总：在读 + 累计实收 -->
        <div
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border"
        >
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">在读学员</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    {{ course.active_students }}
                    <span class="text-xs font-normal text-muted-foreground"
                        >人</span
                    >
                </p>
            </div>
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">累计实收</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    ¥{{ course.total_revenue.toFixed(2) }}
                </p>
            </div>
        </div>

        <!-- 结课总结（结课报告快照） -->
        <Card v-if="course.finishSummary">
            <CardHeader>
                <CardTitle class="text-base">结课总结</CardTitle>
                <p class="text-xs text-muted-foreground">
                    {{ course.finished_at?.slice(0, 16) }} 由
                    {{ course.finished_by_name || '—' }} 执行
                </p>
            </CardHeader>
            <CardContent class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div>
                    <p class="text-xs text-muted-foreground">结算学员</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums">
                        {{ course.finishSummary.settled_students }}
                        <span class="text-xs font-normal text-muted-foreground"
                            >人</span
                        >
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">结课收款</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums">
                        ¥{{ course.finishSummary.collected_amount.toFixed(2) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">待催收欠款</p>
                    <p
                        class="mt-0.5 text-lg font-semibold tabular-nums"
                        :class="
                            course.finishSummary.historical_debt_amount > 0
                                ? 'text-red-600'
                                : ''
                        "
                    >
                        ¥{{
                            course.finishSummary.historical_debt_amount.toFixed(
                                2,
                            )
                        }}
                        <span
                            v-if="course.finishSummary.historical_debt_students"
                            class="text-xs font-normal text-muted-foreground"
                            >（{{
                                course.finishSummary.historical_debt_students
                            }}人）</span
                        >
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        结转课次（待处置）
                    </p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums">
                        {{ course.finishSummary.balance_lessons }}
                        <span class="text-xs font-normal text-muted-foreground"
                            >节 / 可退 ¥{{
                                course.finishSummary.balance_cash_amount.toFixed(
                                    2,
                                )
                            }}</span
                        >
                    </p>
                </div>
                <div
                    class="col-span-2 text-xs text-muted-foreground sm:col-span-4"
                >
                    作废课表
                    {{ course.finishSummary.voided_schedules }} 节 · 取消月缴
                    {{ course.finishSummary.canceled_installments }} 期 ·
                    已完成补课 {{ course.finishSummary.completed_makeups }} 次
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="flex-row items-center justify-between">
                <CardTitle class="text-base"
                    >班级列表（{{ course.classes.length }}）</CardTitle
                >
                <div class="flex gap-2">
                    <Link
                        v-if="course.status === 'active'"
                        :href="`/admin/courses/${course.id}/finish`"
                    >
                        <Button size="sm">课程结课</Button>
                    </Link>
                    <Link
                        v-else
                        :href="`/admin/courses/${course.id}/finish-balances`"
                    >
                        <Button size="sm" variant="outline"
                            >结课余额台账</Button
                        >
                    </Link>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>班级</TableHead>
                            <TableHead>教师</TableHead>
                            <TableHead>时段</TableHead>
                            <TableHead
                                >课表（{{
                                    course.classes[0]?.class_dates.length ?? 0
                                }}
                                天起）</TableHead
                            >
                            <TableHead>状态</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="course.classes.length === 0">
                            <TableCell
                                :colspan="5"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无班级
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="cls in course.classes" :key="cls.id">
                            <TableCell class="font-medium">
                                <Link
                                    :href="`/admin/classes/${cls.id}`"
                                    class="hover:underline"
                                >
                                    {{ cls.name }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ cls.teacher_name ?? '—' }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ cls.time_range }}
                            </TableCell>
                            <TableCell
                                class="max-w-96 truncate text-xs text-muted-foreground"
                            >
                                {{ cls.class_dates.join('、') || '—' }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        statusBadgeClass[cls.status] ??
                                        'bg-gray-100'
                                    "
                                >
                                    {{ statusLabel[cls.status] ?? cls.status }}
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
