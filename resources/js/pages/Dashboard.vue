<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarCheck,
    CheckCircle2,
    ChevronRight,
    GraduationCap,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { Line, Bar } from 'vue-chartjs';
import {
    BarElement,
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
import SpendingRing from '@/components/SpendingRing.vue';
import StatCard from '@/components/StatCard.vue';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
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
    exam: '待录成绩',
};

const todoDotClass: Record<string, string> = {
    attendance: 'bg-red-500',
    trial: 'bg-blue-500',
    payment: 'bg-amber-500',
    makeup: 'bg-violet-500',
    expiring: 'bg-emerald-500',
    exam: 'bg-cyan-500',
};

const incomeChart = computed(() => ({
    labels: props.dashboard.trends.income.labels,
    datasets: [
        {
            label: '月净收入',
            data: props.dashboard.trends.income.data,
            borderColor: '#10b981',
            backgroundColor: (ctx: {
                chart: { chartArea?: { top: number; bottom: number } };
            }) => {
                const area = ctx.chart.chartArea;
                if (!area) return 'rgba(16, 185, 129, 0.12)';
                const { ctx: c } = ctx.chart as unknown as {
                    ctx: CanvasRenderingContext2D;
                };
                const g = c.createLinearGradient(0, area.top, 0, area.bottom);
                g.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
                g.addColorStop(1, 'rgba(16, 185, 129, 0.02)');
                return g;
            },
            fill: true,
            tension: 0.4,
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 4,
        },
    ],
}));

const studentChart = computed(() => ({
    labels: props.dashboard.trends.students.labels,
    datasets: [
        {
            label: '新增学员',
            data: props.dashboard.trends.students.data,
            backgroundColor: '#3b82f6',
            hoverBackgroundColor: '#2563eb',
            borderRadius: 6,
            maxBarThickness: 28,
        },
    ],
}));

/** 图表统一 options：隐藏网格线与 legend、tooltip 深色卡片风 */
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: 'rgba(24, 24, 27, 0.92)',
            padding: 10,
            cornerRadius: 8,
            displayColors: false,
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { display: false },
            ticks: { color: '#a1a1aa', font: { size: 11 } },
        },
        y: {
            grid: { color: 'rgba(161, 161, 170, 0.15)' },
            border: { display: false },
            ticks: { color: '#a1a1aa', font: { size: 11 }, maxTicksLimit: 5 },
        },
    },
};

const formatMoney = (value: number): string =>
    `¥${value.toLocaleString('zh-CN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

/** 本月较上月变化百分比（趋势末位为当月）；数据不足两期返回 undefined */
const monthDelta = (
    data: number[],
): { value: number; label: string } | undefined => {
    if (data.length < 2) {
        return undefined;
    }

    const last = data[data.length - 1] ?? 0;
    const previous = data[data.length - 2] ?? 0;

    if (previous === 0) {
        return last === 0 ? undefined : { value: 100, label: '较上月' };
    }

    return {
        value: Math.round(((last - previous) / previous) * 100),
        label: '较上月',
    };
};

/** 次要指标条：主要数据放大后，次要数据收进细条一行带过 */
const secondaryStats = computed(() => {
    const b = data.value.businessStats;
    const cells: { label: string; value: string; hint?: string }[] = [
        { label: '待缴费', value: String(b.pendingPayments), hint: '人' },
        { label: '试听待确认', value: String(b.trialEnrollments), hint: '人' },
    ];
    if (data.value.canViewFinance) {
        cells.unshift(
            {
                label: '本月新增',
                value: String(b.monthNewStudents),
                hint: '人',
            },
            { label: '本月收入', value: formatMoney(b.monthIncome) },
            { label: '本月退费', value: `-${formatMoney(b.monthRefund)}` },
        );
    }
    return cells;
});

/** 图表合计：近半年净收入 / 新增学员 */
const incomeTotal = computed(() =>
    data.value.trends.income.data.reduce((sum, v) => sum + v, 0),
);
const studentTotal = computed(() =>
    data.value.trends.students.data.reduce((sum, v) => sum + v, 0),
);

const attendanceCategories = computed(() => [
    {
        name: '出勤',
        amount: data.value.attendanceStats.present,
        color: 'stroke-chart-2',
    },
    {
        name: '请假',
        amount: data.value.attendanceStats.leave,
        color: 'stroke-chart-4',
    },
]);
</script>

<template>
    <Head title="仪表盘" />

    <div class="space-y-4 p-6">
        <div class="flex items-baseline gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">仪表盘</h1>
            <p class="text-sm text-muted-foreground">经营概览与今日工作台</p>
        </div>

        <!-- 重点指标：大卡（在读/今日/欠费/净收；teacher 无财务位换本月新增） -->
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <StatCard
                label="在读学员"
                :value="data.stats.active"
                :suffix="`/ 共 ${data.stats.total}`"
                :trend="data.trends.students.data"
                :icon="Users"
            />
            <StatCard
                label="今日班级"
                :value="data.businessStats.todayClasses"
                :icon="CalendarCheck"
            />
            <StatCard
                label="欠费学员"
                :value="data.businessStats.overduePayments"
                tone="negative"
                :icon="AlertTriangle"
            />
            <StatCard
                v-if="data.canViewFinance"
                label="本月净收"
                value-class="text-3xl"
                :value="formatMoney(data.businessStats.monthNetIncome)"
                tone="positive"
                :trend="data.trends.income.data"
                :delta="monthDelta(data.trends.income.data)"
            />
            <StatCard
                v-else
                label="本月新增"
                :value="data.businessStats.monthNewStudents"
                :delta="monthDelta(data.trends.students.data)"
                :icon="UserPlus"
            />
        </div>

        <!-- 次要指标：细线条单行条（本月新增/收入/退费/待缴费/试听） -->
        <div
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border"
            :class="data.canViewFinance ? 'lg:grid-cols-5' : ''"
        >
            <div
                v-for="cell in secondaryStats"
                :key="cell.label"
                class="bg-card p-3.5"
            >
                <p class="text-xs text-muted-foreground">{{ cell.label }}</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    {{ cell.value }}
                    <span
                        v-if="cell.hint"
                        class="text-xs font-normal text-muted-foreground"
                    >
                        {{ cell.hint }}
                    </span>
                </p>
            </div>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            <!-- 今日课表 -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">今日课表</CardTitle>
                </CardHeader>
                <CardContent class="space-y-1.5">
                    <div
                        v-if="data.todayClasses.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        今日无课
                    </div>
                    <div
                        v-for="cls in data.todayClasses"
                        :key="cls.id"
                        class="flex items-center gap-3 rounded-lg border p-2.5 transition-colors hover:border-foreground/20"
                    >
                        <div class="w-12 shrink-0 text-center">
                            <p
                                class="text-sm leading-tight font-semibold tabular-nums"
                            >
                                {{ cls.start_time }}
                            </p>
                            <p
                                class="text-[11px] leading-tight text-muted-foreground tabular-nums"
                            >
                                {{ cls.end_time }}
                            </p>
                        </div>
                        <div class="h-8 w-px shrink-0 bg-border"></div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ cls.class_name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ cls.course_name }}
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
                                class="rounded bg-red-100 px-2 py-1 text-xs text-red-700 dark:bg-red-950/50 dark:text-red-400"
                            >
                                待点名<template v-if="cls.not_marked_count > 0">
                                    （缺
                                    {{ cls.not_marked_count }} 人）</template
                                >
                            </span>
                            <span
                                v-else
                                class="rounded bg-emerald-100 px-2 py-1 text-xs text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400"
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
                <CardContent class="space-y-1">
                    <div
                        v-if="data.todos.length === 0"
                        class="flex flex-col items-center gap-2 py-8 text-muted-foreground"
                    >
                        <div
                            class="flex size-10 items-center justify-center rounded-full bg-muted"
                        >
                            <CheckCircle2 class="size-5 text-emerald-500" />
                        </div>
                        <p class="text-sm">暂无待办</p>
                    </div>
                    <Link
                        v-for="todo in data.todos"
                        :key="todo.id"
                        :href="todo.href"
                        class="group flex items-center gap-2.5 rounded-md px-2 py-2 transition-colors hover:bg-muted/60"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full"
                            :class="
                                todoDotClass[todo.type] ?? 'bg-muted-foreground'
                            "
                        />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ todo.title }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ todo.description }}
                            </p>
                        </div>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground/40 transition-all group-hover:translate-x-0.5 group-hover:text-foreground"
                        />
                    </Link>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- 趋势图 -->
            <Card v-if="data.canViewFinance">
                <CardHeader class="flex-row items-center justify-between">
                    <CardTitle class="text-base">近半年净收入</CardTitle>
                    <p class="text-sm text-muted-foreground">
                        合计
                        <span
                            class="font-semibold text-foreground tabular-nums"
                        >
                            {{ formatMoney(incomeTotal) }}
                        </span>
                    </p>
                </CardHeader>
                <CardContent>
                    <div class="h-56">
                        <Line :data="incomeChart" :options="chartOptions" />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader class="flex-row items-center justify-between">
                    <CardTitle class="text-base">近半年新增学员</CardTitle>
                    <p class="text-sm text-muted-foreground">
                        合计
                        <span
                            class="font-semibold text-foreground tabular-nums"
                        >
                            {{ studentTotal }} 人
                        </span>
                    </p>
                </CardHeader>
                <CardContent>
                    <div class="h-56">
                        <Bar :data="studentChart" :options="chartOptions" />
                    </div>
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
                        class="flex items-center justify-between gap-3 rounded-lg border p-2.5 transition-colors hover:border-foreground/20"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">
                                {{ cls.class_name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ cls.course_name }} ·
                                {{ cls.teacher_name ?? '-' }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-sm font-medium tabular-nums">
                                {{ cls.date }}
                            </p>
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ cls.start_time }}–{{ cls.end_time }}
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>
            <SpendingRing
                title="本月考勤"
                :categories="attendanceCategories"
                :center="{
                    label: '出勤率',
                    value: `${data.attendanceStats.presentRate}%`,
                    caption: `共 ${data.attendanceStats.total} 课次`,
                }"
            />
        </div>
    </div>
</template>
