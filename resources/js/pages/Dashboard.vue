<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarCheck,
    GraduationCap,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { Line, Bar } from 'vue-chartjs';
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LineElement,
    LinearScale,
    PointElement,
    Tooltip,
} from 'chart.js';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Filler,
    Tooltip,
    Legend,
);

interface TodayClass {
    id: number;
    course_name: string;
    class_name: string;
    teacher_name: string | null;
    classroom_name: string | null;
    start_time: string;
    end_time: string;
    has_attendance: boolean;
    needs_attendance: boolean;
    not_marked_count: number;
    attendance_url: string;
}

interface UpcomingClass {
    id: number;
    date: string;
    course_name: string;
    class_name: string;
    teacher_name: string | null;
    classroom_name: string | null;
    start_time: string;
    end_time: string;
}

interface TodoItem {
    id: string;
    type: string;
    title: string;
    description: string;
    href: string;
}

const props = defineProps<{
    dashboard: {
        stats: { total: number; active: number };
        businessStats: {
            todayClasses: number;
            monthIncome: number;
            monthRefund: number;
            monthNetIncome: number;
            monthNewStudents: number;
            pendingPayments: number;
            overduePayments: number;
            trialEnrollments: number;
        };
        todayClasses: TodayClass[];
        upcomingClasses: UpcomingClass[];
        trends: {
            income: { labels: string[]; data: number[] };
            students: { labels: string[]; data: number[] };
        };
        attendanceStats: {
            total: number;
            present: number;
            leave: number;
            presentRate: number;
        };
        todos: TodoItem[];
        canViewFinance: boolean;
    };
}>();

// data 为 props.dashboard 的别名：模板里的 dashboard 会遮蔽 @/routes 的同名路由函数
const data = computed(() => props.dashboard);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: '仪表盘',
                href: dashboard(),
            },
        ] satisfies BreadcrumbItem[],
    },
});

const todoTypeLabels: Record<string, string> = {
    attendance: '漏点名',
    trial: '试听待确认',
    payment: '待缴费',
    makeup: '补课',
    expiring: '即将结课',
};

const todoBadgeClass: Record<string, string> = {
    attendance: 'bg-red-100 text-red-700',
    trial: 'bg-blue-100 text-blue-700',
    payment: 'bg-amber-100 text-amber-700',
    makeup: 'bg-violet-100 text-violet-700',
    expiring: 'bg-emerald-100 text-emerald-700',
};

const incomeChart = computed(() => ({
    labels: props.dashboard.trends.income.labels,
    datasets: [
        {
            label: '月净收入（元）',
            data: props.dashboard.trends.income.data,
            borderColor: 'rgb(16, 185, 129)',
            backgroundColor: 'rgba(16, 185, 129, 0.1)',
            fill: true,
            tension: 0.3,
        },
    ],
}));

const studentChart = computed(() => ({
    labels: props.dashboard.trends.students.labels,
    datasets: [
        {
            label: '新增学员',
            data: props.dashboard.trends.students.data,
            backgroundColor: 'rgba(59, 130, 246, 0.6)',
        },
    ],
}));

const formatMoney = (value: number): string =>
    `¥${value.toLocaleString('zh-CN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
</script>

<template>
    <Head title="仪表盘" />

    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">仪表盘</h1>
            <p class="text-sm text-muted-foreground">经营概览与今日工作台</p>
        </div>

        <!-- 统计卡片 -->
        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardContent class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-muted-foreground">
                                在读学员
                            </p>
                            <p class="text-2xl font-semibold tabular-nums">
                                {{ data.stats.active }}
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                >
                                    / 共 {{ data.stats.total }}
                                </span>
                            </p>
                        </div>
                        <Users class="h-8 w-8 text-blue-500/60" />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-muted-foreground">
                                今日班级
                            </p>
                            <p class="text-2xl font-semibold tabular-nums">
                                {{ data.businessStats.todayClasses }}
                            </p>
                        </div>
                        <CalendarCheck class="h-8 w-8 text-violet-500/60" />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-muted-foreground">
                                本月新增学员
                            </p>
                            <p class="text-2xl font-semibold tabular-nums">
                                {{ data.businessStats.monthNewStudents }}
                            </p>
                        </div>
                        <UserPlus class="h-8 w-8 text-emerald-500/60" />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-muted-foreground">
                                欠费学员
                            </p>
                            <p
                                class="text-2xl font-semibold text-red-600 tabular-nums"
                            >
                                {{ data.businessStats.overduePayments }}
                            </p>
                        </div>
                        <AlertTriangle class="h-8 w-8 text-red-500/60" />
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- 财务卡片（admin/staff） -->
        <div v-if="data.canViewFinance" class="grid gap-4 md:grid-cols-3">
            <Card>
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">本月收入</p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatMoney(data.businessStats.monthIncome) }}
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">本月退费</p>
                    <p
                        class="text-2xl font-semibold text-amber-600 tabular-nums"
                    >
                        -{{ formatMoney(data.businessStats.monthRefund) }}
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <p class="text-sm text-muted-foreground">本月净收</p>
                    <p
                        class="text-2xl font-semibold text-emerald-600 tabular-nums"
                    >
                        {{ formatMoney(data.businessStats.monthNetIncome) }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- 今日课表 -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">今日课表</CardTitle>
                </CardHeader>
                <CardContent class="space-y-2">
                    <div
                        v-if="data.todayClasses.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        今日无课
                    </div>
                    <div
                        v-for="cls in data.todayClasses"
                        :key="cls.id"
                        class="flex items-center justify-between rounded border p-3"
                    >
                        <div>
                            <p class="font-medium">
                                {{ cls.class_name }}
                                <span
                                    class="ml-1 text-xs text-muted-foreground"
                                >
                                    {{ cls.course_name }}
                                </span>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ cls.start_time }}–{{ cls.end_time }}
                                <span v-if="cls.teacher_name">
                                    · {{ cls.teacher_name }}
                                </span>
                                <span v-if="cls.classroom_name">
                                    · {{ cls.classroom_name }}
                                </span>
                            </p>
                        </div>
                        <Link :href="cls.attendance_url">
                            <span
                                v-if="cls.needs_attendance"
                                class="rounded bg-red-100 px-2 py-1 text-xs text-red-700"
                            >
                                待点名<template v-if="cls.not_marked_count > 0">
                                    （缺
                                    {{ cls.not_marked_count }} 人）</template
                                >
                            </span>
                            <span
                                v-else
                                class="rounded bg-emerald-100 px-2 py-1 text-xs text-emerald-700"
                            >
                                已点名
                            </span>
                        </Link>
                    </div>
                </CardContent>
            </Card>

            <!-- 待办 -->
            <Card>
                <CardHeader class="flex-row items-center justify-between">
                    <CardTitle class="text-base">待办事项</CardTitle>
                    <Link
                        href="/admin/todos"
                        class="text-sm text-blue-600 hover:underline"
                    >
                        查看全部
                    </Link>
                </CardHeader>
                <CardContent class="space-y-2">
                    <div
                        v-if="data.todos.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        暂无待办
                    </div>
                    <Link
                        v-for="todo in data.todos"
                        :key="todo.id"
                        :href="todo.href"
                        class="flex items-center justify-between rounded border p-3 hover:bg-muted/50"
                    >
                        <div>
                            <p class="text-sm font-medium">{{ todo.title }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ todo.description }}
                            </p>
                        </div>
                        <span
                            class="rounded px-1.5 py-0.5 text-xs"
                            :class="todoBadgeClass[todo.type] ?? 'bg-gray-100'"
                        >
                            {{ todoTypeLabels[todo.type] ?? todo.type }}
                        </span>
                    </Link>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- 趋势图 -->
            <Card v-if="data.canViewFinance">
                <CardHeader>
                    <CardTitle class="text-base">近半年净收入</CardTitle>
                </CardHeader>
                <CardContent>
                    <Line :data="incomeChart" :options="{ responsive: true }" />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">近半年新增学员</CardTitle>
                </CardHeader>
                <CardContent>
                    <Bar :data="studentChart" :options="{ responsive: true }" />
                </CardContent>
            </Card>
        </div>

        <!-- 即将上课 + 考勤统计 -->
        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">即将上课</CardTitle>
                </CardHeader>
                <CardContent class="space-y-2">
                    <div
                        v-if="data.upcomingClasses.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        暂无排课
                    </div>
                    <div
                        v-for="cls in data.upcomingClasses"
                        :key="`${cls.id}-${cls.date}`"
                        class="flex items-center justify-between rounded border p-3"
                    >
                        <div>
                            <p class="font-medium">{{ cls.class_name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ cls.course_name }} ·
                                {{ cls.teacher_name ?? '-' }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-medium tabular-nums">
                                {{ cls.date }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ cls.start_time }}–{{ cls.end_time }}
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">本月考勤</CardTitle>
                </CardHeader>
                <CardContent>
                    <div class="grid grid-cols-4 gap-2 text-center">
                        <div>
                            <p class="text-2xl font-semibold tabular-nums">
                                {{ data.attendanceStats.total }}
                            </p>
                            <p class="text-xs text-muted-foreground">总课次</p>
                        </div>
                        <div>
                            <p
                                class="text-2xl font-semibold text-emerald-600 tabular-nums"
                            >
                                {{ data.attendanceStats.present }}
                            </p>
                            <p class="text-xs text-muted-foreground">出勤</p>
                        </div>
                        <div>
                            <p
                                class="text-2xl font-semibold text-amber-600 tabular-nums"
                            >
                                {{ data.attendanceStats.leave }}
                            </p>
                            <p class="text-xs text-muted-foreground">请假</p>
                        </div>
                        <div>
                            <p class="text-2xl font-semibold tabular-nums">
                                {{ data.attendanceStats.presentRate }}%
                            </p>
                            <p class="text-xs text-muted-foreground">出勤率</p>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
